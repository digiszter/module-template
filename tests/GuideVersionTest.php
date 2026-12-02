<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The developer's guides (docs/guide/, AGENTS.md) are bound to the module API and the test kit they describe: each one
 * names, in its first lines, the minor versions the lock installs. When the lock moves to a new minor version, the
 * guides are checked against it and their SDK line raised.
 */
final class GuideVersionTest extends TestCase
{
    public function testEveryGuideNamesTheVersionsTheLockInstalls(): void
    {
        $root = dirname(__DIR__);
        $lock = json_decode((string) file_get_contents($root.'/composer.lock'), true);
        $this->assertIsArray($lock);
        $installed = [];
        foreach (['packages', 'packages-dev'] as $section) {
            foreach (is_array($lock[$section] ?? null) ? $lock[$section] : [] as $package) {
                $name = is_array($package) && is_string($package['name'] ?? null) ? $package['name'] : '';
                if (in_array($name, ['school-os/module-api', 'school-os/module-testkit'], true) && is_string($package['version'] ?? null)) {
                    $installed[$name] = (string) preg_replace('/^v?(\d+\.\d+)\..*$/', '$1', $package['version']);
                }
            }
        }
        $this->assertCount(2, $installed, 'the lock installs the module API and the test kit');
        $expected = sprintf('module-api %s, module-testkit %s', $installed['school-os/module-api'] ?? '', $installed['school-os/module-testkit'] ?? '');

        $guides = [...glob($root.'/docs/guide/*.md') ?: [], $root.'/AGENTS.md'];
        $this->assertGreaterThan(1, count($guides));
        foreach ($guides as $guide) {
            $head = implode("\n", array_slice(file($guide) ?: [], 0, 6));
            $this->assertMatchesRegularExpression('/^> SDK: module-api \d+\.\d+, module-testkit \d+\.\d+$/m', $head, basename($guide).' names its SDK');
            $this->assertStringContainsString("> SDK: $expected", $head,
                basename($guide).': the guide describes another version than the lock installs; check it against that version and raise its SDK line');
        }
    }
}
