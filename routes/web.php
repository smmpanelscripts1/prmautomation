<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\AdminAuthenticate;

$lib = '/blueprint_extensions/prmautomation/lib';
if (!is_dir($lib)) {
    $lib = dirname(__DIR__) . '/lib';
}
require_once $lib . '/BlockCatalog.php';
require_once $lib . '/ScriptStore.php';
require_once $lib . '/Runtime.php';
require_once $lib . '/Executor.php';

// Blueprint mounts this file under /extensions/prmautomation
Route::middleware([AdminAuthenticate::class])->prefix('/api')->group(function () {
    Route::get('/catalog', function () {
        return response()->json([
            'blocks' => \PrmAutomation\BlockCatalog::blocks(),
            'env' => \PrmAutomation\BlockCatalog::envVars(),
        ]);
    });

    Route::get('/scripts', function () {
        return response()->json(['scripts' => \PrmAutomation\ScriptStore::list()]);
    });

    Route::get('/scripts/{id}', function (string $id) {
        $script = \PrmAutomation\ScriptStore::get($id);
        if (!$script) {
            return response()->json(['message' => 'Script bulunamadı.'], 404);
        }

        return response()->json(['script' => $script]);
    });

    Route::post('/scripts', function (Request $request) {
        $script = \PrmAutomation\ScriptStore::save([
            'id' => (string) $request->input('id', ''),
            'name' => (string) $request->input('name', 'Yeni Script'),
            'steps' => $request->input('steps', []),
        ]);

        return response()->json(['ok' => true, 'script' => $script]);
    });

    Route::delete('/scripts/{id}', function (string $id) {
        $ok = \PrmAutomation\ScriptStore::delete($id);

        return response()->json(['ok' => $ok], $ok ? 200 : 404);
    });

    Route::post('/validate', function (Request $request) {
        $script = [
            'name' => (string) $request->input('name', ''),
            'steps' => $request->input('steps', []),
        ];

        return response()->json(\PrmAutomation\Executor::validate($script));
    });

    Route::post('/dry-run', function (Request $request) {
        $script = [
            'name' => (string) $request->input('name', 'Yeni Script'),
            'steps' => $request->input('steps', []),
        ];
        $env = $request->input('env', []);
        if (!is_array($env)) {
            $env = [];
        }

        return response()->json(\PrmAutomation\Executor::dryRun($script, $env));
    });

    Route::post('/run', function (Request $request) {
        $scriptId = trim((string) $request->input('script_id', ''));
        if ($scriptId !== '') {
            $stored = \PrmAutomation\ScriptStore::get($scriptId);
            if (!$stored) {
                return response()->json(['message' => 'Script bulunamadı.'], 404);
            }
            $script = $stored;
        } else {
            $script = [
                'name' => (string) $request->input('name', 'Yeni Script'),
                'steps' => $request->input('steps', []),
            ];
        }
        $env = $request->input('env', []);
        if (!is_array($env)) {
            $env = [];
        }

        return response()->json(\PrmAutomation\Executor::run($script, $env));
    });
});
