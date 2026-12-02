<?php

namespace Modules\Bots\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use OGame\Http\Controllers\OGameController;

class BotLogController extends OGameController
{
    public function index(Request $request): View
    {
        $this->setBodyId('admin-bots');

        $selectedBot = $request->query('bot');
        $logFile = storage_path('logs/bots.log');
        if (!File::exists($logFile)) {
            $logFile = storage_path('logs/laravel.log');
        }
        $botLogs = [];

        if (File::exists($logFile)) {
            // Read last 500 lines efficiently without loading entire huge file into RAM
            $lines = [];
            $fp = fopen($logFile, 'r');
            if ($fp) {
                $buffer = '';
                $maxLines = 500;
                fseek($fp, 0, SEEK_END);
                $pos = ftell($fp);

                while ($pos > 0 && count($lines) < $maxLines) {
                    $readSize = min(4096, $pos);
                    $pos -= $readSize;
                    fseek($fp, $pos);
                    $chunk = fread($fp, $readSize) . $buffer;
                    $chunkLines = explode("\n", $chunk);
                    $buffer = array_shift($chunkLines); // first incomplete line stays in buffer

                    while (!empty($chunkLines)) {
                        $line = array_pop($chunkLines);
                        if (!empty(trim($line))) {
                            $lines[] = $line;
                            if (count($lines) >= $maxLines) {
                                break;
                            }
                        }
                    }
                }
                fclose($fp);
            }

            foreach ($lines as $line) {
                if (preg_match('/\b(?:local|production|\w+)\.INFO:\s*(\{.*\})/', $line, $matches)) {
                    $data = json_decode($matches[1], true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        if (empty($selectedBot) || (isset($data['bot']) && str_contains((string)$data['bot'], $selectedBot))) {
                            $botLogs[] = $data;
                        }
                    }
                }
            }
        }

        return view('bots::admin.logs', [
            'logs' => $botLogs,
            'selectedBot' => $selectedBot,
        ]);
    }
}
