<?php

// Makes a repository created from the template a module of its own, once, before the first commit of its own:
//
//   php bin/init.php --name school_trips --package acme/school-trips --namespace 'Acme\SchoolTrips' \
//       --title 'Kirándulások' [--portal-key kirandulasok] [--repository acme/school-trips] \
//       [--without-adapter | --adapter-only]
//
// --name        the module's name (its configuration block, its tables' and rights' prefix, its function ids):
//               lower-case letters, digits and _, 2–40 characters, starting with a letter
// --package     the Composer package (vendor/name)
// --namespace   the PHP namespace of src/ (the tests get <namespace>\Tests)
// --title       the main module's title in the staff menu and on the portals (Hungarian, as the users see it)
// --portal-key  the student and parent portal's address of the module (default: the name with - for _)
// --repository  the GitHub repository (owner/name): composer.json's homepage and support, its immutable releases
//               (default: the package)
//
// The modes: by default the example module with the example adapter; --without-adapter leaves the adapter out (a
// business module only); --adapter-only keeps only the adapter (an adapter module: no screen, no table).
//
// It renames the example's identifiers, removes what the mode leaves out (the `template:module` and
// `template:adapter` blocks), writes a README, keeps composer.lock valid (its content hash) and removes itself; it
// writes no version (the release workflow does). With `gh` (an owner's or admin's login) it switches the repository's
// immutable releases on, pins the host (bin/host-pins.sh init: dev/host.lock and .github/host-artifact), lets Actions
// open the dev host workflow's pull requests and checks the read-only GitHub App's credentials; what it cannot do, it
// names with the steps. Then: composer install, ./ci.sh, git commit. Plain PHP: no Composer needed.
declare(strict_types=1);

const TEMPLATE_PACKAGE = 'digiszter/module-template';
const TEMPLATE_NAMESPACE = 'SchoolOsExample\\Notes';
const TEMPLATE_NAME = 'example_notes';
const TEMPLATE_PORTAL_KEY = 'peldamodul';
const TEMPLATE_TITLE = 'Példamodul';
// what is never rewritten: the guides describe the template's example as it is; the content test's allow-list names
// the template's repository (only its namespace line follows the module, below)
const UNTOUCHED = ['.git', 'vendor', '.dev', 'docs/guide', 'AGENTS.md', 'LICENSE', '.github/workflows/release.yml', 'tests/RepositoryContentTest.php'];

$root = dirname(__DIR__);
$options = getopt('', ['name:', 'package:', 'namespace:', 'title:', 'portal-key:', 'repository:', 'without-adapter', 'adapter-only', 'help']);
if (isset($options['help']) || $options === false) {
    fwrite(STDOUT, implode("\n", array_slice(explode("\n", (string) file_get_contents(__FILE__)), 2, 24))."\n");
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

$kind = $adapterOnly ? 'adapter module' : 'module';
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

    `bin/dev up` needs a login to the host image's registry once ([dev-host.md]($source/docs/guide/dev-host.md)). How a
    module is built, tested and released: [the module developer's guide]($source/docs/guide/README.md); for an agent:
    [AGENTS.md]($source/AGENTS.md).

    ## Release

    A merge to `main` that changes the package releases it: the version and the notes come from the Conventional Commits
    subjects, nothing is written by hand ([releasing.md]($source/docs/guide/releasing.md)).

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

// 5. immutable releases on the repository (a published release's tag and files never change): gh's login must be an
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

// 6. the host's pins (bin/host-pins.sh init, with gh's login): dev/host.lock on the newest dev host release, and
// .github/host-artifact on the newest host artifact a full CI run of School OS tested, so the first host trial runs;
// without them the template's dev/host.lock stays and no host artifact is pinned: the steps are printed
[, $said, $why] = $run(['bash', 'bin/host-pins.sh', 'init']);
if ($why === '') {
    fwrite(STDOUT, $said);
} else {
    fwrite(STDOUT, "The host is NOT pinned ($why). With a gh login that may read the dev host's repository and the School OS host\n"
        ."repository's Actions artifacts: bin/host-pins.sh init, then commit dev/host.lock and .github/host-artifact. Until then\n"
        ."the host trial is \"not available\".\n");
}

// 7. the dev host workflow (.github/workflows/dev-host.yml) opens its pull request with the run's own token: Actions
// may create pull requests in the repository (an owner's or admin's login; an organisation's policy may forbid it)
[, , $why] = $run(['gh', 'api', '-X', 'PUT', "repos/$repository/actions/permissions/workflow", '-f', 'default_workflow_permissions=read',
    '-F', 'can_approve_pull_request_reviews=true']);
if ($why === '') {
    fwrite(STDOUT, "GitHub Actions may open pull requests in $repository (the dev host workflow).\n");
} else {
    fwrite(STDOUT, "GitHub Actions may NOT open pull requests in $repository ($why): the dev host workflow\n"
        ."cannot follow the dev host. An owner or admin switches it on once: Settings → Actions → General → \"Allow GitHub\n"
        ."Actions to create and approve pull requests\" (the organisation's Actions policy must allow it too).\n");
}

// 8. the read-only GitHub App's credentials, which the host trial and the dev host workflow read with: set by whoever
// holds the App's key, never by this script; what is missing is named
$missing = [];
foreach ([['variable', 'SOS_READ_APP_ID'], ['secret', 'SOS_READ_APP_PRIVATE_KEY']] as [$kind, $credential]) {
    [$status, $list] = $run(['gh', $kind, 'list', '-R', $repository, '--json', 'name', '--jq', '.[].name']);
    if ($status !== 0 || !in_array($credential, explode("\n", trim($list)), true)) {
        $missing[] = "the $kind $credential";
    }
}
if ($missing === []) {
    fwrite(STDOUT, "The read-only GitHub App's credentials are set in $repository.\n");
} else {
    fwrite(STDOUT, "Missing in $repository (or not readable with gh's login): ".implode(', ', $missing).". The host trial reads the pinned host\n"
        ."artifact and the dev host workflow the dev host's releases with the read-only GitHub App: whoever holds its key sets\n"
        ."them (gh variable set SOS_READ_APP_ID -R $repository; gh secret set SOS_READ_APP_PRIVATE_KEY -R $repository < key.pem),\n"
        ."and the App is installed on the host repository (Actions: read) and on the dev host's repository (Contents: read).\n");
}

fwrite(STDOUT, "$package ($name, $namespace) is ready".($withoutAdapter ? ', without the adapter' : ($adapterOnly ? ', the adapter only' : ''))
    .". Next: composer install, ./ci.sh, then commit.\n");
