"""Unit tests for ml/colab_api_runner.py credit guardrails and teardown guarantees."""

from __future__ import annotations

import os
import sys
import unittest
from unittest.mock import MagicMock

sys.path.insert(0, os.path.abspath(os.path.join(os.path.dirname(__file__), "..")))

import colab_api_runner as runner  # noqa: E402


class ColabApiRunnerTest(unittest.TestCase):
    def test_select_frugal_spec_prefers_t4_standard(self) -> None:
        specs = [
            {"variant": "VARIANT_GPU", "accelerator": "A100", "shape": "STANDARD"},
            {"variant": "VARIANT_GPU", "accelerator": "T4", "shape": "HIGHMEM"},
            {"variant": "VARIANT_GPU", "accelerator": "T4", "shape": "STANDARD"},
            {"variant": "VARIANT_CPU", "accelerator": "NONE", "shape": "STANDARD"},
        ]
        chosen = runner.select_frugal_spec(specs, preferred_gpu="T4")
        self.assertEqual(chosen, {"variant": "VARIANT_GPU", "accelerator": "T4", "shape": "STANDARD"})

    def test_blocks_expensive_gpu_without_override(self) -> None:
        specs = [{"variant": "VARIANT_GPU", "accelerator": "A100", "shape": "STANDARD"}]
        with self.assertRaises(runner.ColabBudgetError):
            runner.select_frugal_spec(specs, preferred_gpu="A100", allow_expensive_gpu=False)

    def test_falls_back_to_cpu_when_no_t4_eligible(self) -> None:
        specs = [
            {"variant": "VARIANT_GPU", "accelerator": "L4", "shape": "STANDARD"},
            {"variant": "VARIANT_CPU", "accelerator": "NONE", "shape": "STANDARD"},
        ]
        chosen = runner.select_frugal_spec(specs, preferred_gpu="T4")
        self.assertEqual(chosen["variant"], "VARIANT_CPU")

    def test_create_runtime_blocks_a100_payload(self) -> None:
        client = runner.ColabApiClient("dummy-token", session=MagicMock())
        with self.assertRaises(runner.ColabBudgetError):
            client.create_runtime({"variant": "VARIANT_GPU", "accelerator": "A100", "shape": "STANDARD"})

    def test_run_pipeline_always_deletes_runtime_on_failure(self) -> None:
        mock_http = MagicMock()

        def fake_get(url: str, **kwargs):
            resp = MagicMock()
            resp.raise_for_status = MagicMock()
            if url.endswith("/subscription"):
                resp.json.return_value = {"subscriptionTier": "SUBSCRIPTION_TIER_PRO"}
            elif url.endswith("/runtimespecs"):
                resp.json.return_value = {
                    "runtimeSpecs": [{"variant": "VARIANT_GPU", "accelerator": "T4", "shape": "STANDARD"}]
                }
            elif url.endswith("/runtimes"):
                resp.json.return_value = {"runtimes": []}
            return resp

        create_resp = MagicMock()
        create_resp.raise_for_status = MagicMock()
        create_resp.json.return_value = {
            "name": "runtimes/rt-test-123",
            "connectionInfo": {"url": "https://proxy.example.com", "token": "proxy-tok"},
        }
        delete_resp = MagicMock()
        delete_resp.status_code = 204

        mock_http.get.side_effect = fake_get
        mock_http.post.return_value = create_resp
        mock_http.put.side_effect = RuntimeError("Simulated upload failure")
        mock_http.delete.return_value = delete_resp

        orig_client_cls = runner.ColabApiClient
        runner.ColabApiClient = lambda tok: orig_client_cls(tok, session=mock_http)  # type: ignore[misc]
        try:
            tmp_dataset = os.path.join(os.path.dirname(__file__), "tmp_dummy_dataset.jsonl.gz")
            with open(tmp_dataset, "wb") as f:
                f.write(b"dummy")
            args = runner.build_parser().parse_args([
                "--token", "tok-123",
                "--dataset", tmp_dataset,
            ])
            with self.assertRaises(RuntimeError):
                runner.run_pipeline(args)
            mock_http.delete.assert_called_once()
            self.assertIn("runtimes/rt-test-123", mock_http.delete.call_args.args[0])
        finally:
            runner.ColabApiClient = orig_client_cls  # type: ignore[misc]
            if os.path.exists(tmp_dataset):
                os.remove(tmp_dataset)


if __name__ == "__main__":
    unittest.main()
