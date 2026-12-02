<?php

namespace App\Console\Commands;

use App\Services\VerificationHarnessService;
use Illuminate\Console\Command;

class VerifyHarnessCommand extends Command
{
    protected $signature = 'karima:verify
        {--mode=full : Verification profile: quick, full, live, or all}
        {--only= : Comma-separated gate names (invariants,pint,phpstan,pest,frontend-lint,typescript,build-ssr,live-smoke)}
        {--fix : Auto-fix mechanical formatting issues (Pint & vp check --fix) before verifying}
        {--url=http://127.0.0.1:8000 : Base URL for live-smoke HTTP checks}
        {--db-connection= : Run the Pest gate against this database driver instead of sqlite}
        {--db-database= : Database name for --db-connection (required for mysql/pgsql)}
        {--json : Output machine-readable JSON report to stdout}';

    protected $aliases = ['karima:verify-harness'];

    protected $description = 'Run the Autonomous Agent Verification Harness (tiered static, test, SSR build, and live smoke gates)';

    public function handle(VerificationHarnessService $harness): int
    {
        $mode = (string) $this->option('mode');
        $fix = (bool) $this->option('fix');
        $url = (string) $this->option('url');
        $asJson = (bool) $this->option('json');
        $onlyRaw = trim((string) ($this->option('only') ?? ''));
        $only = $onlyRaw !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $onlyRaw))))
            : [];
        try {
            $testDatabase = $this->resolveTestDatabase();
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $asJson) {
            $this->info('Karima Autonomous Agent Verification Harness');
            $this->line('Profile: '.($only !== [] ? implode(', ', $only) : $mode).($fix ? ' (auto-fix enabled)' : ''));
            $this->newLine();
        }

        $report = $harness->run(
            mode: $mode,
            fix: $fix,
            only: $only,
            liveUrl: $url,
            testDatabase: $testDatabase,
        );

        if ($asJson) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $report['passed'] ? self::SUCCESS : self::FAILURE;
        }

        $rows = array_map(static fn (array $gate): array => [
            $gate['name'],
            strtoupper($gate['status']),
            number_format($gate['duration_ms'] / 1000, 2).'s',
            mb_substr($gate['summary'], 0, 80),
        ], $report['gates']);

        $this->table(['Gate', 'Status', 'Duration', 'Summary'], $rows);

        foreach ($report['gates'] as $gate) {
            if ($gate['status'] !== 'failed') {
                continue;
            }

            $this->newLine();
            $this->error("FAILED GATE: {$gate['name']} ({$gate['label']})");
            foreach ($gate['diagnostics'] as $line) {
                $this->line("  • {$line}");
            }
            if ($gate['remediation_hint'] !== null) {
                $this->warn("  Fix hint: {$gate['remediation_hint']}");
            }
        }

        $this->newLine();
        $totalSec = number_format($report['total_duration_ms'] / 1000, 2);
        $this->line("Report saved to: {$report['report_path']}");

        if ($report['passed']) {
            $this->info("VERIFICATION PASSED ({$report['summary']['passed']}/{$report['summary']['total']} gates in {$totalSec}s)");

            return self::SUCCESS;
        }

        $this->error("VERIFICATION FAILED ({$report['summary']['failed']} failed / {$report['summary']['total']} gates in {$totalSec}s)");

        return self::FAILURE;
    }

    /**
     * @return array{connection: string, database: string|null}|null
     */
    private function resolveTestDatabase(): ?array
    {
        $connection = trim((string) ($this->option('db-connection') ?? ''));
        $database = trim((string) ($this->option('db-database') ?? ''));

        if ($connection === '') {
            return null;
        }

        if ($connection !== 'sqlite' && $database === '') {
            throw new \InvalidArgumentException(
                'The --db-database option is required when --db-connection is not sqlite.',
            );
        }

        return [
            'connection' => $connection,
            'database' => $database !== '' ? $database : null,
        ];
    }
}
