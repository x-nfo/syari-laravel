<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * Autonomous Agent Verification Harness for Karima Laravel.
 *
 * Provides deterministic, tiered, machine-readable verification gates
 * (architectural invariants, Pint, PHPStan Level 7, Pest, frontend lint,
 * TypeScript, Vite/Inertia SSR build, and live HTTP smoke + log checks).
 */
class VerificationHarnessService
{
    /** @var array<string, array<int, string>> */
    public const array PROFILES = [
        'quick' => ['invariants', 'pint', 'phpstan', 'pest', 'typescript'],
        'full' => ['invariants', 'pint', 'phpstan', 'pest', 'frontend-lint', 'typescript', 'build-ssr'],
        'live' => ['invariants', 'live-smoke'],
        'all' => ['invariants', 'pint', 'phpstan', 'pest', 'frontend-lint', 'typescript', 'build-ssr', 'live-smoke'],
    ];

    /** @var array<string, string> */
    public const array GATE_LABELS = [
        'invariants' => 'Architectural Invariants & Karima Guards',
        'pint' => 'PHP Code Style (Laravel Pint)',
        'phpstan' => 'PHP Static Analysis (PHPStan Level 7)',
        'pest' => 'Automated Test Suite (Pest)',
        'frontend-lint' => 'Frontend Lint & Format (Vite+ Check)',
        'typescript' => 'TypeScript Type Check (tsc --noEmit)',
        'build-ssr' => 'Production Client Build (& optional Inertia SSR)',
        'live-smoke' => 'Live HTTP Smoke & Log Integrity Probe',
    ];

    /**
     * Execute the requested verification gates and persist a structured JSON report.
     *
     * @param  array<int, string>  $only
     * @param  array{connection: string, database: string|null}|null  $testDatabase
     * @return array{
     *     passed: bool,
     *     mode: string,
     *     timestamp: string,
     *     total_duration_ms: int,
     *     summary: array{total: int, passed: int, failed: int},
     *     report_path: string,
     *     gates: array<int, array{
     *         name: string,
     *         label: string,
     *         status: string,
     *         duration_ms: int,
     *         exit_code: int,
     *         summary: string,
     *         diagnostics: array<int, string>,
     *         remediation_hint: string|null
     *     }>
     * }
     */
    public function run(
        string $mode = 'full',
        bool $fix = false,
        array $only = [],
        ?string $liveUrl = null,
        bool $persistReport = true,
        ?array $testDatabase = null,
    ): array {
        $startedAt = microtime(true);
        $resolvedMode = array_key_exists($mode, self::PROFILES) ? $mode : 'full';
        $gatesToRun = $only !== []
            ? array_values(array_intersect($only, array_keys(self::GATE_LABELS)))
            : self::PROFILES[$resolvedMode];

        $results = [];

        foreach ($gatesToRun as $gateName) {
            $results[] = $this->runGate($gateName, $fix, $liveUrl ?? 'http://127.0.0.1:8000', $testDatabase);
        }

        $passedCount = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'passed'));
        $failedCount = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'failed'));
        $totalDurationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $reportPath = storage_path('app/harness/last-run.json');

        $report = [
            'passed' => $failedCount === 0 && count($results) > 0,
            'mode' => $only !== [] ? 'custom' : $resolvedMode,
            'timestamp' => now()->toIso8601String(),
            'total_duration_ms' => $totalDurationMs,
            'summary' => [
                'total' => count($results),
                'passed' => $passedCount,
                'failed' => $failedCount,
            ],
            'report_path' => $reportPath,
            'gates' => $results,
        ];

        if ($persistReport) {
            $this->persistReport($reportPath, $report);
        }

        return $report;
    }

    /**
     * Run architectural & Karima-specific static invariants (fast, zero external processes).
     *
     * @return array{
     *     name: string,
     *     label: string,
     *     status: string,
     *     duration_ms: int,
     *     exit_code: int,
     *     summary: string,
     *     diagnostics: array<int, string>,
     *     remediation_hint: string|null
     * }
     */
    public function checkInvariants(): array
    {
        $startedAt = microtime(true);
        $violations = [];

        // 1. No debug calls (dd, dump, ray) left in app/
        foreach ($this->phpFilesIn(app_path()) as $file) {
            $contents = File::get($file);
            $relativePath = ltrim(str_replace(base_path(), '', $file), DIRECTORY_SEPARATOR);

            if (preg_match('/(^|[^a-zA-Z0-9_>])(dd|dump|ray)\s*\(/m', $contents) === 1) {
                $violations[] = "Debug helper call found in {$relativePath}";
            }

            // 2. Guard against Laravel 13 Cache::remember returning Eloquent Model directly (serializable_classes=false)
            if (preg_match('/Cache::remember\([^;]+:\s*(?:self|\\\\?App\\\\Models\\\\[A-Za-z0-9_]+)/', $contents) === 1) {
                $violations[] = "Raw Model cached in {$relativePath} (cache plain arrays instead for Laravel 13 serializable_classes=false)";
            }

            // 3. Guard against re-introducing R2 URL text inputs in Filament forms
            if (str_contains($relativePath, 'app/Filament/') && str_contains($contents, '(R2)')) {
                $violations[] = "Legacy R2 URL text input label found in {$relativePath} (use FileUpload instead)";
            }
        }

        // 4. Verify public/storage symlink exists
        $storageLink = public_path('storage');
        if (! is_link($storageLink) && ! is_dir($storageLink)) {
            $violations[] = 'Missing public/storage symlink (run `php artisan storage:link`)';
        }

        // 5. Verify core routes are registered (storefront + admin panel)
        $hasAdminRoute = Route::getRoutes()->getByName('filament.admin.pages.dashboard') !== null;
        $hasStorefrontHome = Route::getRoutes()->getByName('storefront.home') !== null;
        if (! $hasAdminRoute) {
            $violations[] = 'Filament admin dashboard route is not registered';
        }
        if (! $hasStorefrontHome) {
            $violations[] = 'Storefront home route is not registered';
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $passed = $violations === [];

        return [
            'name' => 'invariants',
            'label' => self::GATE_LABELS['invariants'],
            'status' => $passed ? 'passed' : 'failed',
            'duration_ms' => $durationMs,
            'exit_code' => $passed ? 0 : 1,
            'summary' => $passed
                ? 'All 5 Karima architectural invariants passed.'
                : count($violations).' invariant violation(s) detected.',
            'diagnostics' => $violations,
            'remediation_hint' => $passed ? null : 'Resolve each invariant violation listed in diagnostics before proceeding.',
        ];
    }

    /**
     * Probe a running application URL for HTTP 200 health, SSR markers, and zero new laravel.log errors.
     *
     * @return array{
     *     name: string,
     *     label: string,
     *     status: string,
     *     duration_ms: int,
     *     exit_code: int,
     *     summary: string,
     *     diagnostics: array<int, string>,
     *     remediation_hint: string|null
     * }
     */
    public function checkLiveSmoke(string $baseUrl): array
    {
        $startedAt = microtime(true);
        $trimmedBase = rtrim($baseUrl, '/');
        $logPath = storage_path('logs/laravel.log');
        $initialLogSize = File::exists($logPath) ? (int) File::size($logPath) : 0;

        $probes = [
            ['path' => '/id', 'expect' => 'karima'],
            ['path' => '/en', 'expect' => 'karima'],
            ['path' => '/id/collections/all', 'expect' => '<!DOCTYPE html'],
            ['path' => '/id/contact', 'expect' => '<!DOCTYPE html'],
            ['path' => '/sitemap.xml', 'expect' => '<urlset'],
            ['path' => '/admin/login', 'expect' => 'Karima Syari'],
        ];

        $diagnostics = [];
        $checked = 0;

        foreach ($probes as $probe) {
            $url = $trimmedBase.$probe['path'];
            $checked++;

            try {
                $response = Http::timeout(8)->get($url);
                $status = $response->status();
                $body = $response->body();

                if ($status !== 200) {
                    $diagnostics[] = "GET {$probe['path']} returned HTTP {$status}";

                    continue;
                }

                if (str_contains($body, '__PHP_Incomplete_Class') || str_contains($body, 'Ignition') || str_contains($body, 'Whoops, looks like something went wrong')) {
                    $diagnostics[] = "GET {$probe['path']} rendered a server exception page";

                    continue;
                }

                if (stripos($body, $probe['expect']) === false) {
                    $diagnostics[] = "GET {$probe['path']} missing expected marker '{$probe['expect']}'";
                }
            } catch (Throwable $e) {
                $diagnostics[] = "GET {$probe['path']} connection failed: {$e->getMessage()}";
            }
        }

        // Check if any new ERROR lines were written to laravel.log during the probe
        if (File::exists($logPath)) {
            $newSize = (int) File::size($logPath);
            if ($newSize > $initialLogSize) {
                $handle = fopen($logPath, 'rb');
                if ($handle !== false) {
                    fseek($handle, $initialLogSize);
                    $delta = (string) fread($handle, max(1, $newSize - $initialLogSize));
                    fclose($handle);

                    if (preg_match_all('/^\[[^\]]+\]\s+\w+\.ERROR:.*$/m', $delta, $matches) > 0) {
                        foreach (array_slice($matches[0], 0, 5) as $errorLine) {
                            $diagnostics[] = 'New laravel.log error: '.mb_substr(trim($errorLine), 0, 180);
                        }
                    }
                }
            }
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $passed = $diagnostics === [];

        return [
            'name' => 'live-smoke',
            'label' => self::GATE_LABELS['live-smoke'],
            'status' => $passed ? 'passed' : 'failed',
            'duration_ms' => $durationMs,
            'exit_code' => $passed ? 0 : 1,
            'summary' => $passed
                ? "{$checked}/{$checked} live endpoints healthy with 0 new log errors ({$trimmedBase})."
                : count($diagnostics)." live smoke failure(s) against {$trimmedBase}.",
            'diagnostics' => $diagnostics,
            'remediation_hint' => $passed
                ? null
                : "Ensure `php artisan serve` is running at {$trimmedBase} and inspect storage/logs/laravel.log.",
        ];
    }

    /**
     * @param  array{connection: string, database: string|null}|null  $testDatabase
     * @return array{
     *     name: string,
     *     label: string,
     *     status: string,
     *     duration_ms: int,
     *     exit_code: int,
     *     summary: string,
     *     diagnostics: array<int, string>,
     *     remediation_hint: string|null
     * }
     */
    private function runGate(string $gateName, bool $fix, string $liveUrl, ?array $testDatabase = null): array
    {
        $connection = $testDatabase['connection'] ?? 'sqlite';
        $database = $testDatabase['database'] ?? ':memory:';

        return match ($gateName) {
            'invariants' => $this->checkInvariants(),
            'live-smoke' => $this->checkLiveSmoke($liveUrl),
            'pint' => $this->runCommandGate(
                name: 'pint',
                command: $fix ? './vendor/bin/pint && ./vendor/bin/pint --test' : './vendor/bin/pint --test',
                remediationHint: 'Run `./vendor/bin/pint` or `composer verify:fix` to auto-format PHP files.',
            ),
            'phpstan' => $this->runCommandGate(
                name: 'phpstan',
                command: './vendor/bin/phpstan analyse --no-progress',
                remediationHint: 'Fix the PHPStan Level 7 type errors listed in diagnostics (do not suppress with ignores).',
            ),
            'pest' => $this->runCommandGate(
                name: 'pest',
                command: './vendor/bin/pest',
                remediationHint: 'Inspect failing Pest test(s) and re-run `./vendor/bin/pest --filter=...`.',
                env: [
                    'APP_ENV' => 'testing',
                    'APP_MAINTENANCE_DRIVER' => 'file',
                    'BCRYPT_ROUNDS' => '4',
                    'BROADCAST_CONNECTION' => 'null',
                    'CACHE_STORE' => 'array',
                    'DB_CONNECTION' => $connection,
                    'DB_DATABASE' => $database,
                    'DB_URL' => '',
                    'MAIL_MAILER' => 'array',
                    'RAJAONGKIR_API_KEY' => '',
                    'RAJAONGKIR_ORIGIN_ID' => '6186',
                    'QUEUE_CONNECTION' => 'sync',
                    'SESSION_DRIVER' => 'array',
                    'INERTIA_SSR_ENABLED' => 'true',
                    'PULSE_ENABLED' => 'false',
                    'TELESCOPE_ENABLED' => 'false',
                    'NIGHTWATCH_ENABLED' => 'false',
                ],
            ),
            'frontend-lint' => $this->runCommandGate(
                name: 'frontend-lint',
                command: $fix ? 'npm run check:fix && npm run check' : 'npm run check',
                remediationHint: 'Run `npm run check:fix` or `composer verify:fix` to auto-fix frontend formatting/lint.',
            ),
            'typescript' => $this->runCommandGate(
                name: 'typescript',
                command: 'npm run types:check',
                remediationHint: 'Fix TypeScript errors reported by `tsc --noEmit`.',
            ),
            'build-ssr' => $this->runBuildSsrGate(),
            default => [
                'name' => $gateName,
                'label' => $gateName,
                'status' => 'failed',
                'duration_ms' => 0,
                'exit_code' => 1,
                'summary' => "Unknown gate '{$gateName}'.",
                'diagnostics' => ["Gate '{$gateName}' is not registered."],
                'remediation_hint' => 'Use valid gate names: '.implode(', ', array_keys(self::GATE_LABELS)),
            ],
        };
    }

    /**
     * @return array{
     *     name: string,
     *     label: string,
     *     status: string,
     *     duration_ms: int,
     *     exit_code: int,
     *     summary: string,
     *     diagnostics: array<int, string>,
     *     remediation_hint: string|null
     * }
     */
    private function runBuildSsrGate(): array
    {
        $ssrEnabled = (bool) config('inertia.ssr.enabled', false);

        $result = $this->runCommandGate(
            name: 'build-ssr',
            command: $ssrEnabled ? 'npm run build:ssr' : 'npm run build',
            remediationHint: $ssrEnabled
                ? 'Inspect Vite/Rolldown build errors and run `npm run build:ssr`.'
                : 'Inspect Vite/Rolldown build errors and run `npm run build`.',
            timeoutSeconds: 180,
        );

        if ($result['status'] !== 'passed') {
            return $result;
        }

        $missing = [];
        $manifest = public_path('build/manifest.json');
        $ssrBundle = base_path('bootstrap/ssr/app.js');

        if (! File::exists($manifest) || File::size($manifest) === 0) {
            $missing[] = 'Missing or empty public/build/manifest.json';
        }
        if ($ssrEnabled && (! File::exists($ssrBundle) || File::size($ssrBundle) === 0)) {
            $missing[] = 'Missing or empty bootstrap/ssr/app.js';
        }

        if ($missing !== []) {
            $result['status'] = 'failed';
            $result['exit_code'] = 1;
            $result['summary'] = 'Build exited 0 but expected build artifacts are missing.';
            $result['diagnostics'] = $missing;
            $result['remediation_hint'] = $ssrEnabled
                ? 'Verify vite.config.ts Client/SSR entrypoints and re-run `npm run build:ssr`.'
                : 'Verify the Vite client entrypoint and re-run `npm run build`.';
        } else {
            $result['summary'] = $ssrEnabled
                ? 'Client manifest and Inertia SSR bundle built cleanly.'
                : 'Client build manifest built cleanly (SSR disabled).';
        }

        return $result;
    }

    /**
     * @param  array<string, string>  $env
     * @return array{
     *     name: string,
     *     label: string,
     *     status: string,
     *     duration_ms: int,
     *     exit_code: int,
     *     summary: string,
     *     diagnostics: array<int, string>,
     *     remediation_hint: string|null
     * }
     */
    private function runCommandGate(
        string $name,
        string $command,
        string $remediationHint,
        int $timeoutSeconds = 120,
        array $env = [],
    ): array {
        $startedAt = microtime(true);
        $pending = Process::path(base_path())->timeout($timeoutSeconds);
        if ($env !== []) {
            $pending = $pending->env($env);
        }

        $process = $pending->run($command);

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $exitCode = $process->exitCode() ?? 1;
        $passed = $process->successful();
        $combinedOutput = trim($process->output()."\n".$process->errorOutput());

        $diagnostics = $passed ? [] : $this->extractConciseDiagnostics($combinedOutput);

        return [
            'name' => $name,
            'label' => self::GATE_LABELS[$name] ?? $name,
            'status' => $passed ? 'passed' : 'failed',
            'duration_ms' => $durationMs,
            'exit_code' => $exitCode,
            'summary' => $passed ? $this->extractPassSummary($combinedOutput) : ($diagnostics[0] ?? "Command failed with exit code {$exitCode}."),
            'diagnostics' => $diagnostics,
            'remediation_hint' => $passed ? null : $remediationHint,
        ];
    }

    private function extractPassSummary(string $rawOutput): string
    {
        $decoded = json_decode(trim($rawOutput), true);
        if (is_array($decoded) && ($decoded['tool'] ?? null) === 'pest') {
            $tests = (int) ($decoded['tests'] ?? 0);
            $passed = (int) ($decoded['passed'] ?? 0);
            $assertions = (int) ($decoded['assertions'] ?? 0);

            return "{$passed}/{$tests} tests passed ({$assertions} assertions).";
        }

        if (is_array($decoded) && ($decoded['tool'] ?? null) === 'phpstan') {
            return 'PHPStan Level 7 passed (0 errors).';
        }

        return 'Passed cleanly.';
    }

    /**
     * Trim raw tool output into at most 20 concise diagnostic lines for autonomous agent consumption.
     *
     * @return array<int, string>
     */
    private function extractConciseDiagnostics(string $rawOutput): array
    {
        if ($rawOutput === '') {
            return [];
        }

        $decoded = json_decode(trim($rawOutput), true);
        if (is_array($decoded)) {
            if (($decoded['tool'] ?? null) === 'pest' && is_array($decoded['failures'] ?? $decoded['error_details'] ?? null)) {
                $items = [];
                $entries = $decoded['failures'] ?? $decoded['error_details'];
                foreach (array_slice($entries, 0, 15) as $failure) {
                    if (! is_array($failure)) {
                        continue;
                    }
                    $testName = (string) ($failure['test'] ?? 'unknown test');
                    $message = preg_replace('/\s+/', ' ', (string) ($failure['message'] ?? '')) ?? '';
                    $items[] = mb_substr("{$testName}: {$message}", 0, 240);
                }

                if ($items !== []) {
                    return $items;
                }
            }

            if (($decoded['tool'] ?? null) === 'phpstan' && is_array($decoded['error_details'] ?? null)) {
                $items = [];
                foreach ($decoded['error_details'] as $file => $errors) {
                    if (! is_array($errors)) {
                        continue;
                    }
                    $relFile = ltrim(str_replace(base_path(), '', (string) $file), DIRECTORY_SEPARATOR);
                    foreach ($errors as $err) {
                        if (! is_array($err)) {
                            continue;
                        }
                        $line = (string) ($err['line'] ?? '?');
                        $msg = (string) ($err['message'] ?? '');
                        $items[] = mb_substr("{$relFile}:{$line} — {$msg}", 0, 240);
                    }
                }

                if ($items !== []) {
                    return array_slice($items, 0, 20);
                }
            }
        }

        // Strip ANSI escape codes
        $clean = preg_replace('/\x1B\[[0-9;]*[A-Za-z]/', '', $rawOutput) ?? $rawOutput;
        $lines = array_values(array_filter(
            array_map('trim', explode("\n", $clean)),
            static fn (string $line): bool => $line !== '',
        ));

        return array_slice(
            array_map(static fn (string $line): string => mb_substr($line, 0, 260), $lines),
            0,
            20,
        );
    }

    /**
     * @return array<int, string>
     */
    private function phpFilesIn(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function persistReport(string $reportPath, array $report): void
    {
        try {
            File::ensureDirectoryExists(dirname($reportPath));
            File::put($reportPath, (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (Throwable) {
            // Non-fatal if filesystem is read-only
        }
    }
}
