<?php

namespace StructureManager\Console\Commands;

use Illuminate\Console\Command;
use StructureManager\Jobs\SendPluginHealthReport;
use StructureManager\Services\PluginHealth;

class PluginHealthCommand extends Command
{
    protected $signature = 'structure-manager:plugin-health
                            {--force : Send the report even when nothing has changed}
                            {--show : Print the findings here and send nothing}';

    protected $description = 'Report what this install still needs configuring, and anything that cannot reach Discord, to the plugin.health notification category.';

    public function handle(PluginHealth $health): int
    {
        $findings = $health->findings();

        if ($this->option('show')) {
            if ($findings === []) {
                $this->info('Nothing outstanding.');

                return self::SUCCESS;
            }

            foreach ($findings as $finding) {
                $this->line(sprintf(
                    '[%s] %s',
                    strtoupper((string) ($finding['severity'] ?? '?')),
                    (string) ($finding['title'] ?? '')
                ));
                $this->line('    ' . (string) ($finding['detail'] ?? ''));
                if (! empty($finding['action'])) {
                    $this->line('    Where: ' . $finding['action']);
                }
            }

            return self::SUCCESS;
        }

        SendPluginHealthReport::dispatch((bool) $this->option('force'));
        $this->info(sprintf(
            '%d finding(s) found. Report queued; it is only sent if it has changed, or weekly while anything is outstanding.',
            count($findings)
        ));

        return self::SUCCESS;
    }
}
