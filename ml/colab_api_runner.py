"""Automated, credit-safe runner for Phase 19 Bot AI v3 on Google Colab REST API (v1beta).

Uses the official Google Colab API (`https://colaboratory.googleapis.com/v1beta`)
and Jupyter Runtime Proxy (`X-Colab-Runtime-Proxy-Token`) to:
1. Inspect subscription & eligible runtime specs (`--check` = 0 Compute Units).
2. Provision ONLY a T4 STANDARD GPU (blocks A100/V100/L4/H100 unless explicitly allowed).
3. Upload compact dataset + training scripts via `/api/contents/`.
4. Execute training with a strict `--max-minutes` wall-clock cap over Jupyter kernel WS.
5. Download `bot_brain.onnx` to `Modules/Bots/resources/models/bot_brain.onnx`.
6. ALWAYS call `DeleteRuntime` (`DELETE /v1beta/{runtime}`) in `finally:`.
"""

from __future__ import annotations

import argparse
import base64
import hashlib
import json
import os
import socket
import ssl
import struct
import sys
import time
import urllib.parse
import uuid
from typing import Any

import requests

COLAB_API_BASE = "https://colaboratory.googleapis.com/v1beta"
EXPENSIVE_ACCELERATORS = ("A100", "H100", "V100", "L4")


class ColabBudgetError(RuntimeError):
    """Raised when an operation violates credit/GPU safety guardrails."""


class MinimalWebSocket:
    """Zero-dependency RFC 6455 TLS WebSocket client for Jupyter kernel channels."""

    def __init__(self, url: str, headers: dict[str, str], timeout: float = 30.0) -> None:
        parsed = urllib.parse.urlparse(url)
        host = parsed.hostname or ""
        port = parsed.port or (443 if parsed.scheme == "wss" else 80)
        path = parsed.path or "/"
        if parsed.query:
            path += "?" + parsed.query

        raw_sock = socket.create_connection((host, port), timeout=timeout)
        if parsed.scheme == "wss":
            ctx = ssl.create_default_context()
            self.sock: socket.socket = ctx.wrap_socket(raw_sock, server_hostname=host)
        else:
            self.sock = raw_sock
        self.sock.settimeout(timeout)

        key = base64.b64encode(os.urandom(16)).decode("ascii")
        req_lines = [
            f"GET {path} HTTP/1.1",
            f"Host: {host}",
            "Upgrade: websocket",
            "Connection: Upgrade",
            f"Sec-WebSocket-Key: {key}",
            "Sec-WebSocket-Version: 13",
        ]
        for k, v in headers.items():
            req_lines.append(f"{k}: {v}")
        req_lines.append("")
        req_lines.append("")
        self.sock.sendall("\r\n".join(req_lines).encode("utf-8"))

        buf = b""
        while b"\r\n\r\n" not in buf:
            chunk = self.sock.recv(4096)
            if not chunk:
                raise ConnectionError("WebSocket handshake closed unexpectedly.")
            buf += chunk
        status_line = buf.split(b"\r\n", 1)[0].decode("latin1")
        if "101" not in status_line:
            raise ConnectionError(f"WebSocket handshake failed: {status_line}")

        expected_accept = base64.b64encode(
            hashlib.sha1((key + "258EAFA5-E914-47DA-95CA-C5AB0DC85B11").encode("ascii")).digest()
        ).decode("ascii")
        if expected_accept.encode("ascii") not in buf:
            raise ConnectionError("Invalid Sec-WebSocket-Accept from Jupyter proxy.")

        self._rx_buf = buf.split(b"\r\n\r\n", 1)[1]

    def _recv_exact(self, n: int) -> bytes:
        while len(self._rx_buf) < n:
            chunk = self.sock.recv(65536)
            if not chunk:
                raise EOFError("WebSocket connection closed.")
            self._rx_buf += chunk
        out = self._rx_buf[:n]
        self._rx_buf = self._rx_buf[n:]
        return out

    def send_text(self, text: str) -> None:
        payload = text.encode("utf-8")
        mask_key = os.urandom(4)
        header = bytearray([0x81])
        length = len(payload)
        if length < 126:
            header.append(0x80 | length)
        elif length < 65536:
            header.append(0x80 | 126)
            header.extend(struct.pack("!H", length))
        else:
            header.append(0x80 | 127)
            header.extend(struct.pack("!Q", length))
        header.extend(mask_key)
        masked = bytes(b ^ mask_key[i % 4] for i, b in enumerate(payload))
        self.sock.sendall(bytes(header) + masked)

    def recv_text(self) -> str | None:
        while True:
            b1, b2 = self._recv_exact(2)
            opcode = b1 & 0x0F
            masked = (b2 & 0x80) != 0
            length = b2 & 0x7F
            if length == 126:
                (length,) = struct.unpack("!H", self._recv_exact(2))
            elif length == 127:
                (length,) = struct.unpack("!Q", self._recv_exact(8))
            mask_key = self._recv_exact(4) if masked else b""
            data = self._recv_exact(length)
            if masked:
                data = bytes(b ^ mask_key[i % 4] for i, b in enumerate(data))
            if opcode == 0x8:  # Close
                return None
            if opcode == 0x9:  # Ping -> Pong
                pong_mask = os.urandom(4)
                p_hdr = bytes([0x8A, 0x80 | len(data)]) + pong_mask
                self.sock.sendall(p_hdr + bytes(b ^ pong_mask[i % 4] for i, b in enumerate(data)))
                continue
            if opcode in (0x1, 0x2):
                return data.decode("utf-8", errors="replace")

    def close(self) -> None:
        try:
            self.sock.close()
        except OSError:
            pass


class ColabApiClient:
    """Thin client for `colaboratory.googleapis.com/v1beta` + Jupyter runtime proxy."""

    def __init__(self, oauth_token: str, session: requests.Session | None = None) -> None:
        self.token = oauth_token.strip()
        self.http = session or requests.Session()

    def _headers(self) -> dict[str, str]:
        return {
            "Authorization": f"Bearer {self.token}",
            "Content-Type": "application/json",
        }

    def get_subscription(self) -> dict[str, Any]:
        resp = self.http.get(f"{COLAB_API_BASE}/subscription", headers=self._headers(), timeout=20)
        resp.raise_for_status()
        return resp.json()

    def list_runtime_specs(self) -> list[dict[str, Any]]:
        resp = self.http.get(f"{COLAB_API_BASE}/runtimespecs", headers=self._headers(), timeout=20)
        resp.raise_for_status()
        return resp.json().get("runtimeSpecs", [])

    def list_runtimes(self) -> list[dict[str, Any]]:
        resp = self.http.get(f"{COLAB_API_BASE}/runtimes", headers=self._headers(), timeout=20)
        resp.raise_for_status()
        return resp.json().get("runtimes", [])

    def get_runtime(self, runtime_name: str) -> dict[str, Any]:
        resp = self.http.get(f"{COLAB_API_BASE}/{runtime_name}", headers=self._headers(), timeout=20)
        resp.raise_for_status()
        return resp.json()

    def create_runtime(self, runtime_spec: dict[str, Any], allow_expensive_gpu: bool = False) -> dict[str, Any]:
        accel = str(runtime_spec.get("accelerator", "NONE")).upper()
        if any(tag in accel for tag in EXPENSIVE_ACCELERATORS) and not allow_expensive_gpu:
            raise ColabBudgetError(
                f"Blocked expensive GPU '{accel}' to protect monthly Colab credits. Pass --allow-expensive-gpu to override."
            )

        params = {"requestId": str(uuid.uuid4())}
        payload = {"runtimeSpec": runtime_spec}
        resp = self.http.post(
            f"{COLAB_API_BASE}/runtimes",
            headers=self._headers(),
            params=params,
            json=payload,
            timeout=60,
        )
        resp.raise_for_status()
        data = resp.json()

        # Poll LRO if CreateRuntime returned an operation
        if "operations/" in str(data.get("name", "")) and not data.get("done", False):
            op_name = data["name"]
            for _ in range(40):
                time.sleep(3)
                op_resp = self.http.get(f"{COLAB_API_BASE}/{op_name}", headers=self._headers(), timeout=20)
                op_resp.raise_for_status()
                op_data = op_resp.json()
                if op_data.get("done"):
                    if "error" in op_data:
                        raise RuntimeError(f"CreateRuntime failed: {op_data['error']}")
                    return op_data.get("response", op_data)
            raise TimeoutError("Timed out waiting for Colab CreateRuntime operation.")

        return data

    def delete_runtime(self, runtime_name: str) -> None:
        resp = self.http.delete(f"{COLAB_API_BASE}/{runtime_name}", headers=self._headers(), timeout=20)
        if resp.status_code not in (200, 202, 204, 404):
            resp.raise_for_status()

    def upload_file(self, base_url: str, proxy_token: str, remote_path: str, local_path: str) -> None:
        with open(local_path, "rb") as f:
            b64 = base64.b64encode(f.read()).decode("ascii")
        url = f"{base_url.rstrip('/')}/api/contents/{remote_path.lstrip('/')}"
        resp = self.http.put(
            url,
            headers={"X-Colab-Runtime-Proxy-Token": proxy_token, "Content-Type": "application/json"},
            json={"type": "file", "format": "base64", "content": b64},
            timeout=60,
        )
        resp.raise_for_status()

    def download_file(self, base_url: str, proxy_token: str, remote_path: str, local_path: str) -> None:
        url = f"{base_url.rstrip('/')}/api/contents/{remote_path.lstrip('/')}"
        resp = self.http.get(
            url,
            headers={"X-Colab-Runtime-Proxy-Token": proxy_token},
            params={"content": "1", "format": "base64"},
            timeout=60,
        )
        resp.raise_for_status()
        data = resp.json()
        content = data.get("content", "")
        raw = base64.b64decode(content)
        os.makedirs(os.path.dirname(os.path.abspath(local_path)), exist_ok=True)
        with open(local_path, "wb") as f:
            f.write(raw)

    def create_session(self, base_url: str, proxy_token: str, notebook_path: str = "phase19_runner.ipynb") -> str:
        url = f"{base_url.rstrip('/')}/api/sessions"
        resp = self.http.post(
            url,
            headers={"X-Colab-Runtime-Proxy-Token": proxy_token, "Content-Type": "application/json"},
            json={"path": notebook_path, "type": "notebook", "name": notebook_path, "kernel": {"name": "python3"}},
            timeout=30,
        )
        resp.raise_for_status()
        return resp.json()["kernel"]["id"]

    def execute_code(
        self,
        base_url: str,
        proxy_token: str,
        kernel_id: str,
        code: str,
        timeout_seconds: float = 600.0,
    ) -> None:
        ws_base = base_url.rstrip("/").replace("https://", "wss://").replace("http://", "ws://")
        ws_url = f"{ws_base}/api/kernels/{kernel_id}/channels"
        msg_id = str(uuid.uuid4())
        session_id = str(uuid.uuid4())

        ws = MinimalWebSocket(ws_url, headers={"X-Colab-Runtime-Proxy-Token": proxy_token}, timeout=30.0)
        try:
            execute_msg = {
                "header": {
                    "msg_id": msg_id,
                    "username": "ogamex",
                    "session": session_id,
                    "msg_type": "execute_request",
                    "version": "5.3",
                },
                "parent_header": {},
                "metadata": {},
                "content": {
                    "code": code,
                    "silent": False,
                    "store_history": False,
                    "user_expressions": {},
                    "allow_stdin": False,
                    "stop_on_error": True,
                },
                "buffers": [],
                "channel": "shell",
            }
            ws.send_text(json.dumps(execute_msg))

            deadline = time.monotonic() + timeout_seconds
            while time.monotonic() < deadline:
                raw = ws.recv_text()
                if raw is None:
                    break
                msg = json.loads(raw)
                if msg.get("parent_header", {}).get("msg_id") != msg_id:
                    continue
                mtype = msg.get("msg_type")
                content = msg.get("content", {})
                if mtype == "stream":
                    sys.stdout.write(content.get("text", ""))
                    sys.stdout.flush()
                elif mtype == "error":
                    tb = "\n".join(content.get("traceback", []))
                    raise RuntimeError(f"Colab kernel execution error:\n{tb}")
                elif mtype == "status" and content.get("execution_state") == "idle":
                    return
            raise TimeoutError(f"Timed out waiting for Colab execution after {timeout_seconds:.0f}s.")
        finally:
            ws.close()


def select_frugal_spec(specs: list[dict[str, Any]], preferred_gpu: str = "T4", allow_expensive_gpu: bool = False) -> dict[str, Any]:
    """Select the cheapest eligible T4 STANDARD spec (or CPU fallback if requested)."""
    gpu_upper = preferred_gpu.upper()
    if any(tag in gpu_upper for tag in EXPENSIVE_ACCELERATORS) and not allow_expensive_gpu:
        raise ColabBudgetError(
            f"Refusing expensive GPU '{preferred_gpu}'. Use T4 (default) or pass --allow-expensive-gpu."
        )

    for spec in specs:
        variant = str(spec.get("variant", "")).upper()
        accel = str(spec.get("accelerator", "")).upper()
        shape = str(spec.get("shape", "STANDARD")).upper()
        if variant == "VARIANT_GPU" and accel == gpu_upper and shape == "STANDARD":
            return {"variant": "VARIANT_GPU", "accelerator": gpu_upper, "shape": "STANDARD"}

    for spec in specs:
        variant = str(spec.get("variant", "")).upper()
        accel = str(spec.get("accelerator", "")).upper()
        if variant == "VARIANT_GPU" and accel == gpu_upper:
            return {
                "variant": "VARIANT_GPU",
                "accelerator": accel,
                "shape": str(spec.get("shape", "STANDARD")),
            }

    if specs:
        # Safe CPU fallback instead of accidentally picking A100/L4/V100
        for spec in specs:
            if str(spec.get("variant", "")).upper() == "VARIANT_CPU":
                return {
                    "variant": "VARIANT_CPU",
                    "accelerator": str(spec.get("accelerator", "NONE")),
                    "shape": str(spec.get("shape", "STANDARD")),
                }

    raise ColabBudgetError(f"No eligible frugal '{preferred_gpu}' or CPU spec found in {specs!r}")


def resolve_oauth_token(cli_token: str | None) -> str:
    token = (cli_token or os.environ.get("COLAB_OAUTH_TOKEN") or "").strip()
    if token:
        return token
    raise ColabBudgetError(
        "Missing Colab OAuth token. Set COLAB_OAUTH_TOKEN or pass --token.\n"
        "Tip: authenticate via `google-colab-cli` (`colab auth`) or Google OAuth with scope "
        "`https://www.googleapis.com/auth/colaboratory`."
    )


def run_pipeline(args: argparse.Namespace) -> int:
    token = resolve_oauth_token(args.token)
    client = ColabApiClient(token)

    if args.cleanup:
        runtimes = client.list_runtimes()
        if not runtimes:
            print("[Colab API] No active runtimes to clean up.")
            return 0
        for rt in runtimes:
            name = rt.get("name", "")
            if name:
                print(f"[Colab API] Deleting active runtime: {name}")
                client.delete_runtime(name)
        return 0

    sub = client.get_subscription()
    tier = sub.get("subscriptionTier", sub)
    print(f"[Colab API] Subscription: {tier}")

    specs = client.list_runtime_specs()
    chosen = select_frugal_spec(specs, preferred_gpu=args.gpu, allow_expensive_gpu=args.allow_expensive_gpu)
    print(f"[Colab API] Selected spec: {chosen} | Max minutes: {args.max_minutes} (~0.15-0.30 CU on T4)")

    active = client.list_runtimes()
    if active:
        print(f"[Colab API] Warning: {len(active)} active runtime(s) already running: {[r.get('name') for r in active]}")

    if args.check:
        print("[Colab API] --check complete (0 Compute Units consumed).")
        return 0

    if not os.path.isfile(args.dataset):
        raise FileNotFoundError(f"Dataset not found: {args.dataset}. Run `php artisan bot:export-ai-dataset` first.")

    runtime_name: str | None = None
    try:
        rt = client.create_runtime(chosen, allow_expensive_gpu=args.allow_expensive_gpu)
        runtime_name = rt.get("name")
        if not runtime_name:
            raise RuntimeError(f"CreateRuntime returned no runtime name: {rt}")

        conn = rt.get("connectionInfo") or client.get_runtime(runtime_name).get("connectionInfo") or {}
        base_url = conn["url"]
        proxy_token = conn["token"]
        print(f"[Colab API] Runtime provisioned: {runtime_name}")

        # Upload dataset and ML training files (v9 168D action-aware pipeline)
        uploads = [
            ("dataset.jsonl.gz", args.dataset),
            ("battle_ffi.py", os.path.join(args.ml_dir, "battle_ffi.py")),
            ("ogame_sim.py", os.path.join(args.ml_dir, "ogame_sim.py")),
            ("ogame_vec_env.py", os.path.join(args.ml_dir, "ogame_vec_env.py")),
            ("benchmark_ai.py", os.path.join(args.ml_dir, "benchmark_ai.py")),
            ("train_bot_ai.py", os.path.join(args.ml_dir, "train_bot_ai.py")),
        ]
        if args.battle_lib and os.path.isfile(args.battle_lib):
            uploads.append(("libbattle_engine_ffi.so", args.battle_lib))

        for remote_name, local_path in uploads:
            print(f"[Colab API] Uploading {local_path} -> {remote_name}")
            client.upload_file(base_url, proxy_token, remote_name, local_path)

        kernel_id = client.create_session(base_url, proxy_token)
        train_code = (
            "import subprocess, sys\n"
            "subprocess.check_call([sys.executable, '-m', 'pip', '-q', 'install', 'onnx', 'onnxscript', 'onnxruntime'])\n"
            "import argparse\n"
            "from train_bot_ai import train_and_export\n"
            f"args = argparse.Namespace(dataset='dataset.jsonl.gz', "
            f"battle_lib={'\"libbattle_engine_ffi.so\"' if (args.battle_lib and os.path.isfile(args.battle_lib)) else 'None'}, "
            f"output='bot_brain.onnx', export_test_fixture=None, hidden_dim=384, num_blocks=5, passes=2, "
            f"synth_macro=120000, bc_epochs=45, raid_epochs=35, rl_episodes=140, "
            f"rl_batch_envs=0, rl_horizon=48, sim_battles=60000, lr=1e-3, "
            f"max_minutes={float(args.max_minutes)}, seed=42, init_checkpoint=None, save_checkpoint=None, cpu=False)\n"
            "train_and_export(args)\n"
        )
        print(f"[Colab API] Executing training on kernel {kernel_id} (cap {args.max_minutes} min)...")
        client.execute_code(base_url, proxy_token, kernel_id, train_code, timeout_seconds=args.max_minutes * 60.0 + 120.0)

        print(f"[Colab API] Downloading bot_brain.onnx -> {args.output}")
        client.download_file(base_url, proxy_token, "bot_brain.onnx", args.output)
        size_kb = os.path.getsize(args.output) / 1024.0
        print(f"[Colab API] Saved {args.output} ({size_kb:.1f} KB)")
        return 0
    finally:
        if runtime_name:
            print(f"[Colab API] Releasing runtime immediately ({runtime_name}) to stop Compute Unit billing...")
            try:
                client.delete_runtime(runtime_name)
                print("[Colab API] Runtime deleted cleanly.")
            except Exception as exc:
                print(f"[Colab API] WARNING: failed to delete runtime {runtime_name}: {exc}", file=sys.stderr)


def build_parser() -> argparse.ArgumentParser:
    p = argparse.ArgumentParser(description="Run OGameX Bot AI v9 training via Google Colab API")
    p.add_argument("--token", type=str, default=None, help="Colab OAuth2 bearer token (or set COLAB_OAUTH_TOKEN)")
    p.add_argument("--check", action="store_true", help="Inspect subscription & T4 spec only (0 CU)")
    p.add_argument("--cleanup", action="store_true", help="Delete any active Colab runtimes immediately")
    p.add_argument("--gpu", type=str, default="T4", help="Target GPU (default: T4)")
    p.add_argument("--allow-expensive-gpu", action="store_true", help="Override safety block on A100/H100/V100/L4")
    p.add_argument("--max-minutes", type=float, default=8.0, help="Hard wall-clock budget cap in minutes")
    p.add_argument("--dataset", type=str, default="storage/app/bot_ai/dataset.jsonl.gz")
    p.add_argument("--battle-lib", type=str, default="storage/rust-libs/libbattle_engine_ffi.so")
    p.add_argument("--ml-dir", type=str, default="ml")
    p.add_argument("--output", type=str, default="Modules/Bots/resources/models/bot_brain.onnx")
    return p


if __name__ == "__main__":
    try:
        raise SystemExit(run_pipeline(build_parser().parse_args()))
    except ColabBudgetError as err:
        print(f"[Colab API Guardrail] {err}", file=sys.stderr)
        raise SystemExit(2)
