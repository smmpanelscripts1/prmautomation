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
require_once $lib . '/ScriptBundle.php';
require_once $lib . '/HostConfig.php';
require_once $lib . '/Runtime.php';
require_once $lib . '/Executor.php';
require_once $lib . '/JobStore.php';
require_once $lib . '/JobRunner.php';

// Blueprint mounts this file under /extensions/prmautomation
Route::middleware([AdminAuthenticate::class])->prefix('/api')->group(function () {
    Route::get('/catalog', function () {
        return response()->json([
            'blocks' => \PrmAutomation\BlockCatalog::blocks(),
            'env' => \PrmAutomation\BlockCatalog::envVars(),
        ]);
    });

    Route::get('/host', function () {
        return response()->json(['host' => \PrmAutomation\HostConfig::publicStatus()]);
    });

    Route::post('/host', function (Request $request) {
        $status = \PrmAutomation\HostConfig::save([
            'sshHost' => (string) $request->input('sshHost', ''),
            'sshUser' => (string) $request->input('sshUser', ''),
            'sshPass' => (string) $request->input('sshPass', ''),
            'sshPort' => (string) $request->input('sshPort', '22'),
            'ip' => (string) $request->input('ip', ''),
        ]);

        return response()->json(['ok' => true, 'host' => $status]);
    });

    Route::get('/scripts', function () {
        return response()->json(['scripts' => \PrmAutomation\ScriptStore::list()]);
    });

    Route::get('/scripts/{id}', function (string $id) {
        $script = \PrmAutomation\ScriptStore::get($id);
        if (!$script) {
            return response()->json(['message' => 'Script bulunamadı.'], 404);
        }

        return response()->json([
            'script' => $script,
            'requirements' => \PrmAutomation\ScriptStore::requirements($script),
        ]);
    });

    Route::get('/scripts/{id}/requirements', function (string $id) {
        $script = \PrmAutomation\ScriptStore::get($id);
        if (!$script) {
            return response()->json(['message' => 'Script bulunamadı.'], 404);
        }

        return response()->json([
            'id' => $script['id'] ?? $id,
            'name' => $script['name'] ?? $id,
            'steps' => isset($script['steps']) && is_array($script['steps']) ? count($script['steps']) : 0,
            'requirements' => \PrmAutomation\ScriptStore::requirements($script),
        ]);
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

    Route::get('/scripts/{id}/export', function (string $id, Request $request) {
        $script = \PrmAutomation\ScriptStore::get($id);
        if (!$script) {
            return response()->json(['message' => 'Script bulunamadı.'], 404);
        }
        $as = strtolower((string) $request->query('format', 'json'));
        if ($as === 'zip') {
            try {
                $bin = \PrmAutomation\ScriptBundle::exportZip($script);
            } catch (\Throwable $e) {
                return response()->json(['message' => $e->getMessage()], 500);
            }
            $fname = preg_replace('/[^a-z0-9_-]+/i', '-', (string) ($script['name'] ?? $id)) . '.prm.zip';

            return response($bin, 200, [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => 'attachment; filename="' . $fname . '"',
            ]);
        }

        return response()->json(\PrmAutomation\ScriptBundle::export($script));
    });

    Route::post('/scripts/export', function (Request $request) {
        $scriptId = trim((string) $request->input('id', ''));
        $script = null;
        if ($scriptId !== '') {
            $script = \PrmAutomation\ScriptStore::get($scriptId);
        }
        if (!$script) {
            $script = [
                'id' => (string) $request->input('id', ''),
                'name' => (string) $request->input('name', 'Yeni Script'),
                'steps' => $request->input('steps', []),
                'version' => (int) $request->input('version', 1),
            ];
        }
        $as = strtolower((string) $request->input('format', $request->query('format', 'json')));
        if ($as === 'zip') {
            try {
                $bin = \PrmAutomation\ScriptBundle::exportZip($script);
            } catch (\Throwable $e) {
                return response()->json(['message' => $e->getMessage()], 500);
            }
            $fname = preg_replace('/[^a-z0-9_-]+/i', '-', (string) ($script['name'] ?? 'script')) . '.prm.zip';

            return response($bin, 200, [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => 'attachment; filename="' . $fname . '"',
            ]);
        }

        return response()->json(\PrmAutomation\ScriptBundle::export($script));
    });

    Route::post('/scripts/import', function (Request $request) {
        $keepId = filter_var($request->input('keep_id', true), FILTER_VALIDATE_BOOLEAN);

        // Zip upload (multipart)
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $ext = strtolower((string) $file->getClientOriginalExtension());
            if ($ext === 'zip' || $file->getMimeType() === 'application/zip') {
                try {
                    $bundle = \PrmAutomation\ScriptBundle::bundleFromZipFile($file->getRealPath());
                    $result = \PrmAutomation\ScriptBundle::import($bundle, $keepId);
                } catch (\InvalidArgumentException $e) {
                    return response()->json(['message' => $e->getMessage()], 422);
                } catch (\Throwable $e) {
                    return response()->json(['message' => 'Import failed: ' . $e->getMessage()], 500);
                }

                return response()->json($result);
            }
            // .json / .prm.json file upload
            $raw = file_get_contents($file->getRealPath());
            $bundle = json_decode((string) $raw, true);
            if (!is_array($bundle)) {
                return response()->json(['message' => 'Geçersiz JSON dosyası.'], 422);
            }
            try {
                $result = \PrmAutomation\ScriptBundle::import($bundle, $keepId);
            } catch (\InvalidArgumentException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            } catch (\Throwable $e) {
                return response()->json(['message' => 'Import failed: ' . $e->getMessage()], 500);
            }

            return response()->json($result);
        }

        $bundle = $request->all();
        if (isset($bundle['bundle']) && is_array($bundle['bundle'])) {
            $bundle = $bundle['bundle'];
        }
        try {
            $result = \PrmAutomation\ScriptBundle::import($bundle, $keepId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Import failed: ' . $e->getMessage()], 500);
        }

        return response()->json($result);
    });

    Route::post('/validate', function (Request $request) {
        $script = [
            'name' => (string) $request->input('name', ''),
            'steps' => $request->input('steps', []),
        ];

        return response()->json(\PrmAutomation\Executor::validate($script));
    });

    Route::post('/dry-run', function (Request $request) {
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
        $env = \PrmAutomation\HostConfig::mergeEnv($env);

        return response()->json(\PrmAutomation\Executor::dryRun($script, $env));
    });

    Route::post('/run', function (Request $request) {
        if (is_file('/var/run/docker.sock')) {
            @chmod('/var/run/docker.sock', 0666);
        }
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
        $env = \PrmAutomation\HostConfig::mergeEnv($env);
        $async = filter_var($request->input('async', true), FILTER_VALIDATE_BOOLEAN);
        if ($async) {
            return response()->json(\PrmAutomation\JobRunner::start($script, $env));
        }

        return response()->json(\PrmAutomation\Executor::run($script, $env));
    });

    Route::get('/jobs/{id}', function (string $id, Request $request) {
        $job = \PrmAutomation\JobStore::get($id);
        if (!$job) {
            return response()->json(['message' => 'Job bulunamadı.'], 404);
        }
        $after = (int) $request->query('after', 0);

        return response()->json([
            'job' => $job,
            'log' => \PrmAutomation\JobStore::logs($id, $after),
        ]);
    });

    Route::get('/jobs-active', function () {
        $job = \PrmAutomation\JobStore::latestActive();
        if (!$job) {
            return response()->json(['job' => null, 'log' => []]);
        }

        return response()->json([
            'job' => $job,
            'log' => \PrmAutomation\JobStore::logs((string) $job['id'], 0),
        ]);
    });
});
