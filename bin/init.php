<?php

// Makes a repository created from the template a module of its own, once, before the first commit of its own:
//
//   php bin/init.php --name school_trips --package acme/school-trips --namespace 'Acme\SchoolTrips' \
//       --title 'Kirándulások' [--portal-key kirandulasok] [--repository acme/school-trips] \
//       [--license proprietary] [--without-adapter | --adapter-only]
//
// --name        the module's name (its configuration block, its tables' and rights' prefix, its function ids):
//               lower-case letters, digits and _, 2–40 characters, starting with a letter
// --package     the Composer package (vendor/name)
// --namespace   the PHP namespace of src/ (the tests get <namespace>\Tests)
// --title       the main module's title in the staff menu and on the portals (Hungarian, as the users see it)
// --portal-key  the student and parent portal's address of the module (default: the name with - for _)
// --repository  the GitHub repository (owner/name): composer.json's homepage and support, its immutable releases
//               (default: the package)
// --license     the licence of the module's own code: proprietary or an SPDX identifier (default: Apache-2.0, the
//               template's); the code taken over from the template stays Apache-2.0 with its NOTICE either way
//
// The modes: by default the example module with the example adapter; --without-adapter leaves the adapter out (a
// business module only); --adapter-only keeps only the adapter (an adapter module: no screen, no table).
//
// It renames the example's identifiers, removes what the mode leaves out (the `template:module` and
// `template:adapter` blocks), writes a README, keeps composer.lock valid (its content hash) and removes itself; it
// writes no version (the release workflow does). It keeps the template's Apache-2.0 licence and attributions: with an
// own licence the template's LICENSE becomes LICENSE-APACHE (as it is) and LICENSE the module's own; NOTICE keeps the
// template's notice under the module's own. It keeps the template's pin of School OS (dev/host.lock: a released,
// public development image by digest, which the School OS workflow moves on). With `gh` (an owner's or admin's login) it
// switches the repository's immutable releases on and lets Actions open the School OS workflow's pull requests; what it
// cannot do, it names with the steps. Then: composer install, ./ci.sh, git commit. Plain PHP: no Composer needed.
declare(strict_types=1);

const TEMPLATE_PACKAGE = 'digiszter/module-template';
const TEMPLATE_NAMESPACE = 'SchoolOsExample\\Notes';
const TEMPLATE_NAME = 'example_notes';
const TEMPLATE_PORTAL_KEY = 'peldamodul';
const TEMPLATE_TITLE = 'Példamodul';
const TEMPLATE_LICENSE = 'Apache-2.0';
// what is never rewritten: the guides describe the template's example as it is; the content test's allow-list names
// the template's repository (only its namespace line follows the module, below)
const UNTOUCHED = ['.git', 'vendor', '.dev', 'docs/guide', 'AGENTS.md', 'LICENSE', 'NOTICE', '.github/workflows/release.yml', 'tests/RepositoryContentTest.php'];

$root = dirname(__DIR__);
$options = getopt('', ['name:', 'package:', 'namespace:', 'title:', 'portal-key:', 'repository:', 'license:', 'without-adapter', 'adapter-only', 'help']);
if (isset($options['help']) || $options === false) {
    fwrite(STDOUT, implode("\n", array_slice(explode("\n", (string) file_get_contents(__FILE__)), 2, 28))."\n");
    exit(0);
}
$fail = static function (string $message): never {
    fwrite(STDERR, "bin/init.php: $message\n");
    exit(2);
};
$option = static fn (string $name): string => is_string($options[$name] ?? null) ? trim($options[$name]) : '';

$composer = json_decode((string) file_get_contents("$root/composer.json"), true);
if (!is_array($composer) || ($composer['name'] ?? '') !== TEMPLATE_PACKAGE) {
    $fail('this repository is no longer the template (composer.json names another package): it runs once');
}
$name = $option('name');
$package = $option('package');
$namespace = trim($option('namespace'), '\\');
$title = $option('title');
$portalKey = $option('portal-key') !== '' ? $option('portal-key') : str_replace('_', '-', $name);
$repository = $option('repository') !== '' ? $option('repository') : $package;
$license = $option('license') !== '' ? $option('license') : TEMPLATE_LICENSE;
$withoutAdapter = isset($options['without-adapter']);
$adapterOnly = isset($options['adapter-only']);

// the module API's own rules (Manifest, StudentPortalModule), so the host accepts what this writes
if (preg_match('/^[a-z][a-z0-9_]{1,39}$/', $name) !== 1) {
    $fail('--name: lower-case letters, digits and _, 2–40 characters, starting with a letter');
}
if ($name === TEMPLATE_NAME) {
    $fail('--name: the module needs a name of its own');
}
if (preg_match('~^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$~', $package) !== 1 || $package === TEMPLATE_PACKAGE) {
    $fail('--package: a Composer package name of its own (vendor/name)');
}
if (preg_match('/^[A-Z][A-Za-z0-9]*(\\\\[A-Z][A-Za-z0-9]*)+$/', $namespace) !== 1 || str_starts_with($namespace, 'SchoolOs\\')
    || $namespace === TEMPLATE_NAMESPACE) {
    $fail('--namespace: a namespace of its own, at least Vendor\\Name (SchoolOs\\ is the module API\'s)');
}
// the title lands in PHP strings, comments, views, help headers and Markdown: letters, digits, spaces and plain
// punctuation only (an apostrophe is escaped in a PHP string; quotes, backslashes, markup and template signs are refused)
if (preg_match("/^[\\p{L}\\p{N}][\\p{L}\\p{N} '’.,()–-]{0,39}$/u", $title) !== 1) {
    $fail('--title: 1–40 characters: letters, digits, spaces and \' ’ . , ( ) – -, starting with a letter or digit');
}
if (preg_match('/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/', $portalKey) !== 1 || strlen($portalKey) < 2 || strlen($portalKey) > 40) {
    $fail('--portal-key: lower-case letters, digits and -, 2–40 characters');
}
if (preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~', $repository) !== 1) {
    $fail('--repository: owner/name');
}
// Composer's own value for a closed licence, or one SPDX identifier (a LicenseRef- of one's own too)
if (preg_match('/^(proprietary|LicenseRef-[A-Za-z0-9.-]+|[A-Za-z0-9][A-Za-z0-9.+-]{0,63})$/', $license) !== 1) {
    $fail('--license: proprietary or one SPDX identifier (Apache-2.0, MIT, LicenseRef-…)');
}
if ($withoutAdapter && $adapterOnly) {
    $fail('--without-adapter and --adapter-only exclude each other');
}

$remove = static function (string $path) use ($root): void {
    $full = "$root/$path";
    if (is_dir($full) && !is_link($full)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            assert($item instanceof SplFileInfo);
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($full);
    } elseif (file_exists($full) || is_link($full)) {
        unlink($full);
    }
};

// 1. what the mode leaves out
$gone = ['bin/init.php', 'bin/init-selftest.sh', '.github/workflows/template.yml'];
if ($withoutAdapter) {
    array_push($gone, 'src/Adapter', 'tests/WebsitePostersTest.php', 'tests/Support/SyntheticWebsite.php', 'dev/mock/posters',
        'dev/secrets/website_token');
}
if ($adapterOnly) {
    foreach (glob("$root/src/*") ?: [] as $path) {
        if (basename($path) !== 'Adapter') {
            $gone[] = 'src/'.basename($path);
        }
    }
    array_push($gone, 'tests/NotesModuleTest.php', 'tests/NoteFeedTest.php', 'database', 'public', 'docs/help', 'dev/sample-school',
        'bin/push-notes.php');
}
foreach ($gone as $path) {
    $remove($path);
}
$cut = $withoutAdapter ? 'adapter' : ($adapterOnly ? 'module' : null);

// 2. the module class of an adapter module
if ($adapterOnly) {
    file_put_contents("$root/src/AdapterModule.php", <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace SchoolOsExample\Notes;

        use SchoolOs\ModuleApi\Integration\IntegrationAdapter;
        use SchoolOs\ModuleApi\Manifest;
        use SchoolOs\ModuleApi\Module;
        use SchoolOs\ModuleApi\Registrar;
        use SchoolOs\ModuleApi\Settings\Setting;
        use SchoolOs\ModuleApi\Website\WebsiteFeedSource;
        use SchoolOsExample\Notes\Adapter\WebsitePosters;

        /**
         * An adapter module: an in-process adapter of an existing function (core.website_feed, {@see WebsitePosters}) and the
         * setting it reads; no screen, no table. The installation binds it (adapters.core.website_feed.<instance>).
         */
        final class AdapterModule implements Module
        {
            public const NAME = 'example_notes';
            /** The provider of its core.website_feed adapter ({@see WebsitePosters}). */
            public const POSTERS = self::NAME.'.posters';

            public function manifest(): Manifest
            {
                return new Manifest(self::NAME);
            }

            public function register(Registrar $registrar): void
            {
                // the host's poster sync calls it once the installation binds it; the host builds it per call, for the
                // instance it serves
                $registrar->integrationAdapter(new IntegrationAdapter(self::POSTERS, WebsiteFeedSource::FUNCTION, WebsiteFeedSource::VERSION, WebsitePosters::class));
                $registrar->setting('posters_url', Setting::string()->pattern('~^(|https://[^\s/?#@]+/[^\s#]*)$~')->default('')
                    ->example('https://www.example.org/posters/{instance}.json')
                    ->describe('the website\'s poster list for core.website_feed; {instance} is the bound instance; the binding\'s endpoints allow it and the images'));
            }
        }

        PHP);
}

// 3. the identifiers, the blocks of the mode, the file names
$replace = [
    TEMPLATE_NAMESPACE => $namespace,
    TEMPLATE_NAME => $name,
    str_replace('_', '-', TEMPLATE_NAME) => str_replace('_', '-', $name),
    TEMPLATE_PORTAL_KEY => $portalKey,
    TEMPLATE_TITLE => $title,
];
if ($adapterOnly) {
    $replace['NotesModule'] = 'AdapterModule';
}
// in a PHP file the title is escaped inside single-quoted strings ('Teacher\\'s notes'); elsewhere it is written as it is
$replacePhp = static function (string $code) use ($replace, $title): string {
    $inString = [TEMPLATE_TITLE => addcslashes($title, "'\\")] + $replace;
    $out = '';
    foreach (token_get_all($code) as $token) {
        if (is_string($token)) {
            $out .= $token;
        } elseif ($token[0] === T_CONSTANT_ENCAPSED_STRING && str_starts_with($token[1], "'")) {
            $out .= strtr($token[1], $inString);
        } else {
            $out .= strtr($token[1], $replace);
        }
    }
    return $out;
};
$untouched = static function (string $relative): bool {
    foreach (UNTOUCHED as $path) {
        if ($relative === $path || str_starts_with($relative, "$path/")) {
            return true;
        }
    }
    return false;
};
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
    assert($file instanceof SplFileInfo);
    $relative = substr($file->getPathname(), strlen($root) + 1);
    if ($file->isFile() && !$file->isLink() && !$untouched($relative) && !in_array($relative, ['composer.json', 'composer.lock'], true)) {
        $files[] = $relative;
    }
}
sort($files);
foreach ($files as $relative) {
    $path = "$root/$relative";
    $text = (string) file_get_contents($path);
    if (str_contains($text, "\0")) {
        continue;   // an image
    }
    $lines = [];
    $skipping = false;
    foreach (explode("\n", $text) as $line) {
        if (preg_match('/template:(module|adapter)-(begin|end)\b/', $line, $marker) === 1) {
            $skipping = $marker[1] === $cut && $marker[2] === 'begin';
            continue;
        }
        if (!$skipping) {
            $lines[] = $line;
        }
    }
    $new = str_ends_with($relative, '.php') ? $replacePhp(implode("\n", $lines)) : strtr(implode("\n", $lines), $replace);
    if (count($lines) !== substr_count($text, "\n") + 1) {
        $new = (string) preg_replace("/\n{3,}/", "\n\n", $new);   // no gap where a block was
    }
    if ($new !== $text) {
        file_put_contents($path, $new);
    }
    $renamed = strtr($relative, [TEMPLATE_NAME => $name, str_replace('_', '-', TEMPLATE_NAME) => str_replace('_', '-', $name)]);
    if ($renamed !== $relative) {
        rename($path, "$root/$renamed");
    }
}

// the content test is left as it is, but its namespace is the tests' (autoload-dev's <namespace>\Tests)
$contentTest = "$root/tests/RepositoryContentTest.php";
if (is_file($contentTest)) {
    file_put_contents($contentTest, str_replace('namespace '.TEMPLATE_NAMESPACE.'\\Tests;', 'namespace '.$namespace.'\\Tests;',
        (string) file_get_contents($contentTest)));
}

// 4. the package: composer.json (no version: a release's version is its tag), the lock's content hash, the README
$composer['name'] = $package;
$composer['license'] = $license;
$composer['description'] = $adapterOnly ? "$title: a School OS adapter module." : "$title: a School OS module.";
$composer['homepage'] = "https://github.com/$repository";
$composer['support'] = ['issues' => "https://github.com/$repository/issues", 'source' => "https://github.com/$repository"];
$composer['autoload']['psr-4'] = [$namespace.'\\' => 'src/'];
$composer['autoload-dev']['psr-4'] = [$namespace.'\\Tests\\' => 'tests/'];
$composer['extra']['school-os-module'] = ['name' => $name, 'module' => $namespace.'\\'.($adapterOnly ? 'AdapterModule' : 'NotesModule')];
file_put_contents("$root/composer.json", json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

// Composer's own content hash of the lock (its Locker): the keys that decide the dependencies, sorted, as compact JSON
// (decoded as objects: the lock's empty objects stay objects)
$lock = json_decode((string) file_get_contents("$root/composer.lock"));
if ($lock instanceof stdClass) {
    $relevant = array_intersect_key($composer, array_flip(['name', 'version', 'require', 'require-dev', 'conflict', 'replace',
        'provide', 'minimum-stability', 'prefer-stable', 'repositories', 'extra']));
    if (isset($composer['config']['platform'])) {
        $relevant['config']['platform'] = $composer['config']['platform'];
    }
    ksort($relevant);
    $lock->{'content-hash'} = md5((string) json_encode($relevant, 0));
    file_put_contents("$root/composer.lock", json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
}

// 5. the licences: the module's own code is under --license; what it took over from the template stays Apache-2.0 with
// the template's notice (Apache-2.0, section 4): its text and the NOTICE go with every copy (both are in the package)
$year = date('Y');
$templateNotice = (string) file_get_contents("$root/NOTICE");
$ownLicense = $license !== TEMPLATE_LICENSE;
$apacheFile = $ownLicense ? 'LICENSE-APACHE' : 'LICENSE';
if ($ownLicense) {
    rename("$root/LICENSE", "$root/$apacheFile");
    $terms = $license === 'proprietary'
        ? "All rights reserved: its own code may be used, copied, changed and distributed only as its owners allow."
        : "Its own code is licensed under $license (an SPDX identifier); put that licence's full text below.";
    file_put_contents("$root/LICENSE", <<<TXT
        $package
        Copyright $year the owners of $repository

        $terms

        It was created from the School OS module template: the code taken over from it stays under the Apache License,
        Version 2.0 ($apacheFile), with the attributions in NOTICE; both go with every copy.

        TXT);
}
file_put_contents("$root/NOTICE", <<<TXT
    $package
    Copyright $year the owners of $repository

    Its own code: $license (LICENSE). It was created from the School OS module template: bin/init.php changed the
    template's files (the module's identifiers, the parts its mode leaves out) and the module changes them further. The
    code taken over from the template stays under the Apache License, Version 2.0 ($apacheFile), with the template's
    notice:

    $templateNotice
    TXT);

$kind = $adapterOnly ? 'adapter module' : 'module';
$licenceLine = match (true) {
    !$ownLicense => 'Apache-2.0 (`LICENSE`).',
    $license === 'proprietary' => 'Proprietary, all rights reserved by its owners (`LICENSE`).',
    default => "Its own code: $license (`LICENSE`).",
};
// the README, the guides and AGENTS.md stay in the repository, out of the package (.gitattributes): absolute links
$source = "https://github.com/$repository/blob/main";
file_put_contents("$root/README.md", <<<MD
    # $package

    $title: a School OS $kind (`$name`), built on the module API and tested with its test kit.

    ## Development

    ```sh
    composer install
    ./ci.sh          # the whole check, the same as CI: tests, PHPStan, the module boundary
    bin/dev up       # a local School OS with a synthetic school and this working copy installed
    ```

    `bin/dev up` runs the School OS release pinned in `dev/host.lock`, its public development image: no login
    ([dev-image.md]($source/docs/guide/dev-image.md)). How a module is built, tested and released: [the module
    developer's guide]($source/docs/guide/README.md); for an agent: [AGENTS.md]($source/AGENTS.md).

    ## Release

    A merge to `main` that changes the package releases it: the version and the notes come from the Conventional Commits
    subjects, nothing is written by hand ([releasing.md]($source/docs/guide/releasing.md)).

    ## Licence

    $licenceLine
    It was created from the [School OS module template](https://github.com/digiszter/module-template): the code taken
    over from it stays under the Apache License, Version 2.0 (`$apacheFile`), with the attributions in `NOTICE`; both go
    with every copy of the package.

    `bin/dev` runs School OS's development image, which is subject to the School OS Development License, not to this
    package's licence. Its full text, with the licence structure it builds on, is public:
    [school-os-license](https://github.com/digiszter/integration-contract/tree/main/school-os-license) (each version under
    the tag of the integration contract version that carried it).

    MD);

// a command's exit status, its output and why it failed ([status, stdout, why]: the last line of its error output, gh's
// marked as gh's; empty when it succeeded); a command that cannot start (proc_open fails) gives status -1
$run = static function (array $command): array {
    $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__));
    if (!is_resource($process)) {
        return [-1, '', "$command[0] is not installed"];
    }
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $error = trim((string) stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $lines = explode("\n", $error);
    $why = $error !== '' ? trim(end($lines)) : "exit $status";
    return [$status, $out, $status === 0 ? '' : ($command[0] !== 'gh' || str_starts_with($why, 'gh: ') ? $why : "gh: $why")];
};

// 6. immutable releases on the repository (a published release's tag and files never change): gh's login must be an
// owner's or admin's; without it the steps are printed, nothing fails
[, , $why] = $run(['gh', 'api', '-X', 'PUT', "repos/$repository/immutable-releases"]);
if ($why === '') {
    fwrite(STDOUT, "Immutable releases are on for $repository.\n");
} else {
    fwrite(STDOUT, "Immutable releases are NOT on for $repository ($why). An owner or admin of the repository switches them on once,\n"
        ."before the first release: gh api -X PUT repos/$repository/immutable-releases, or on GitHub: Settings → General →\n"
        ."Releases → \"Enable release immutability\". The repository is --repository's (default: the package); the release\n"
        ."workflow warns on every release until they are on.\n");
}

// 7. School OS: the template's dev/host.lock stays (a released development image by digest, read anonymously); the
// School OS workflow (.github/workflows/school-os.yml) moves it to each newer release of its channel
$lockText = is_file("$root/dev/host.lock") ? (string) file_get_contents("$root/dev/host.lock") : '';
if (preg_match('/^# School OS (\S+): .* Channel: (stable|fast)\./m', $lockText, $pinned) === 1) {
    fwrite(STDOUT, "dev/host.lock pins School OS $pinned[1] (channel $pinned[2]); the School OS workflow moves it to each newer\n"
        ."release. Now: bin/host-pins.sh follow (--channel fast follows the fast releases too).\n");
} else {
    fwrite(STDOUT, "dev/host.lock names no School OS release: bin/host-pins.sh follow pins the newest one, then commit it.\n");
}

// 8. the School OS workflow (.github/workflows/school-os.yml) opens its pull request with the run's own token: Actions
// may create pull requests in the repository (an owner's or admin's login; an organisation's policy may forbid it)
[, , $why] = $run(['gh', 'api', '-X', 'PUT', "repos/$repository/actions/permissions/workflow", '-f', 'default_workflow_permissions=read',
    '-F', 'can_approve_pull_request_reviews=true']);
if ($why === '') {
    fwrite(STDOUT, "GitHub Actions may open pull requests in $repository (the School OS workflow).\n");
} else {
    fwrite(STDOUT, "GitHub Actions may NOT open pull requests in $repository ($why): the School OS workflow\n"
        ."cannot follow School OS's releases. An owner or admin switches it on once: Settings → Actions → General → \"Allow\n"
        ."GitHub Actions to create and approve pull requests\" (the organisation's Actions policy must allow it too).\n");
}

fwrite(STDOUT, match (true) {
    !$ownLicense => "Licence: Apache-2.0, the template's (LICENSE); NOTICE names the module and keeps the template's notice.\n",
    $license === 'proprietary' => "Licence: the module's own code is proprietary (LICENSE: fill in its owners); the code taken over from\n"
        ."the template stays Apache-2.0 (LICENSE-APACHE, as it is) and NOTICE keeps the template's notice: both go with every copy.\n",
    default => "Licence: the module's own code is $license (LICENSE: put the licence's full text in it); the code taken over from\n"
        ."the template stays Apache-2.0 (LICENSE-APACHE, as it is) and NOTICE keeps the template's notice: both go with every copy.\n",
});
fwrite(STDOUT, "$package ($name, $namespace) is ready".($withoutAdapter ? ', without the adapter' : ($adapterOnly ? ', the adapter only' : ''))
    .". Next: composer install, ./ci.sh, then commit.\n");
