<?php

namespace Tests\Feature\Security;

use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * CI fails on known vulnerabilities and Dependabot keeps the dependencies
 * current: a guard against these being dropped by accident.
 */
class DependencyAuditTest extends TestCase
{
    public function test_ci_audits_the_dependencies(): void
    {
        $workflow = Yaml::parseFile(base_path('.github/workflows/tests.yml'));

        $this->assertContains('composer audit --locked', $this->commands($workflow['jobs']['php']));
        $this->assertContains('npm audit --omit=dev --audit-level=high', $this->commands($workflow['jobs']['js']));
    }

    public function test_dependabot_updates_every_ecosystem_weekly(): void
    {
        $updates = collect(Yaml::parseFile(base_path('.github/dependabot.yml'))['updates']);

        $this->assertEqualsCanonicalizing(
            ['composer', 'npm', 'github-actions'],
            $updates->pluck('package-ecosystem')->all(),
        );

        foreach ($updates as $update) {
            $this->assertSame('weekly', $update['schedule']['interval']);
            $this->assertSame(['minor', 'patch'], $update['groups']['minor-and-patch']['update-types']);
        }
    }

    /** @return list<string> */
    private function commands(array $job): array
    {
        return collect($job['steps'])->pluck('run')->filter()->values()->all();
    }
}
