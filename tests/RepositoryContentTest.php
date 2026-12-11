<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The repository is public and generic: it names no institution, host, person or private address, and no planning ids.
 * Addresses are the ones it needs (its own repository, as composer.json's homepage names it, the template's, the module
 * API's and the integration contract's repositories (the last: School OS's licence texts), GitHub's API, a standard's, a
 * placeholder, the development host's mock vendor) or the reserved examples only: example.org, example.test and the
 * documentation addresses.
 */
final class RepositoryContentTest extends TestCase
{
    private const ALLOWED_ADDRESSES = 'github\.com/digiszter/(?:module-template|module-api|module-testkit|integration-contract)\b|github\.com/[<$]|mock/|api\.github\.com\b|www\.apache\.org\b'
        .'|www\.w3\.org\b|docs\.renovatebot\.com\b|getcomposer\.org\b|semver\.org\b|keepachangelog\.com\b|www\.conventionalcommits\.org\b'
        .'|[a-z0-9.-]*\bexample\.(?:org|test)\b|192\.0\.2\.\d+\b|\$|<|\{';

    public function testItNamesNoInstitutionHostOrPlanningId(): void
    {
        $root = dirname(__DIR__);
        $composer = json_decode((string) file_get_contents($root.'/composer.json'), true);
        $homepage = is_array($composer) && is_string($composer['homepage'] ?? null) ? $composer['homepage'] : '';
        $own = $homepage !== '' ? preg_quote((string) preg_replace('~^https?://~', '', $homepage), '~').'\b|' : '';
        $forbidden = [
            'an address other than its own, a dependency\'s, a standard\'s or a reserved example' =>
                '~https?://(?!'.$own.self::ALLOWED_ADDRESSES.')[a-z0-9.-]+~i',
            'a planning id' => '/\b(?:D|T)-\d{2,3}\b|\b[A-Z]{3}-\d{4}\b|#\d{3,}/',
            'a real domain' => '/@(?![a-z0-9.-]*\bexample\.(?:org|test)\b)[a-z0-9.-]+\.[a-z]{2,}/i',
            'a private address' => '/\b(?:192\.168|172\.(?:1[6-9]|2\d|3[01]))\.\d+\.\d+|\b10\.\d+\.\d+\.\d+/',
        ];
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['vendor', '.git', '.dev', '.phpunit.cache', 'composer.lock'], true),
        ));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile() || $file->getPathname() === __FILE__) {
                continue;
            }
            $text = (string) file_get_contents($file->getPathname());
            foreach ($forbidden as $what => $pattern) {
                if (preg_match($pattern, $text, $match) === 1) {
                    $found[] = substr($file->getPathname(), strlen($root) + 1).': '.$what.' ('.$match[0].')';
                }
            }
        }
        $this->assertSame([], $found);
    }
}
