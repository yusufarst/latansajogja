<?php

use Symfony\Component\Process\Process;

/*
| T-OPS-01, T-DP-04 and T-OPS-04 as far as a Pest test can reach them: the real image smoke (a built image, PostgreSQL 18,
| Docker Compose) runs only in GitHub Actions (.github/workflows/release.yml, docker/smoke/image-smoke.sh) and the production
| smoke only against the live app (.github/workflows/smoke.yml). These tests pin down what those runs rely on, so a change
| that would silently weaken the pipeline fails here first: pinned bases, no migration at start-up, a non-root image without
| secrets, tests or docs, least-privilege workflows, the release classification and the deployment safeguards (no Coolify
| token in GitHub: merging the release pull request deploys through Coolify's GitHub App source, COMMON-STANDARD §12.4).
*/

function opsPipelineFile(string $path): string
{
    return (string) file_get_contents(base_path($path));
}

/** The lines of a file without comments and blank lines. */
function opsPipelineCode(string $path): string
{
    return implode("\n", array_filter(array_map('trim', explode("\n", opsPipelineFile($path))), fn (string $line) => $line !== '' && ! str_starts_with($line, '#')));
}

/** @return list<string> */
function opsPipelineWorkflows(): array
{
    return glob(base_path('.github/workflows/*.yml')) ?: [];
}

test('T-OPS-01 every base of the Dockerfile is pinned by digest and the runtime is a non-root, migration-free image', function () {
    $dockerfile = opsPipelineFile('Dockerfile');

    preg_match_all('/^FROM\s+(\S+)/m', $dockerfile, $froms);
    expect($froms[1])->toHaveCount(6);
    foreach ($froms[1] as $from) {
        expect($from)->toMatch('/@sha256:[0-9a-f]{64}$/');
    }

    $code = opsPipelineCode('Dockerfile');
    expect($code)->toContain('AUTORUN_ENABLED=true')->toContain('AUTORUN_LARAVEL_MIGRATION=false')->toContain('PHP_OPCACHE_ENABLE=1')
        ->toContain('USER www-data')->toContain('install-php-extensions gd exif intl zip bcmath')
        ->toContain('app:warm-fonts')->toContain('org.opencontainers.image.revision=${APP_VERSION}')
        ->not->toContain('AUTORUN_LARAVEL_MIGRATION_ISOLATION')->not->toContain('AUTORUN_LARAVEL_MIGRATION=true');
    // The last instruction that sets the user is the non-root one, and nothing runs a migration, a seeder or a reset.
    preg_match_all('/^USER\s+(\S+)/m', $code, $users);
    expect(end($users[1]))->toBe('www-data');
    expect($code)->not->toMatch('/artisan\s+(migrate|db:seed|db:wipe|app:migrate)/');
    // The binaries that arrive from outside carry a checksum that the build verifies.
    expect(substr_count($code, 'sha256sum -c'))->toBeGreaterThanOrEqual(2)->and($code)->toContain('PostgreSQL) 18\\.');
    // Build assertions: no .env, tests, docs or contracts reach the image.
    expect($code)->toContain('test ! -e .env && test ! -e tests && test ! -e docs && test ! -e contracts');
})->group('T-OPS-01');

test('T-OPS-01 .dockerignore keeps secrets, tests, docs, contracts and dependencies out of the image', function () {
    $ignored = array_map('trim', explode("\n", opsPipelineFile('.dockerignore')));

    foreach (['.git', '.env', '.env.*', 'node_modules', 'tests', 'docs', 'contracts', 'deploy', 'docker', 'storage/app', 'storage/logs'] as $entry) {
        expect(collect($ignored)->contains(fn (string $line) => rtrim($line, '/') === $entry || str_starts_with($line, $entry.'/') || str_starts_with($line, '/'.$entry)))
            ->toBeTrue("{$entry} is not excluded by .dockerignore");
    }
    expect(collect($ignored)->contains('!.env.example'))->toBeFalse();
})->group('T-OPS-01');

test('T-OPS-01 deploy/ pins one digest for both applications; the ops application runs ops:work, the web application does not', function () {
    $web = opsPipelineCode('deploy/Dockerfile');
    $ops = opsPipelineCode('deploy/ops/Dockerfile');

    foreach ([$web, $ops] as $file) {
        preg_match_all('/^FROM\s+(\S+)/m', $file, $froms);
        expect($froms[1])->toHaveCount(1)->and($froms[1][0])->toMatch('#^ghcr\.io/yusufarst/latansajogja@sha256:[0-9a-f]{64}$#');
    }
    expect(preg_match('/^FROM\s+(\S+)/m', $web, $a) && preg_match('/^FROM\s+(\S+)/m', $ops, $b) ? $a[1] === $b[1] : false)->toBeTrue();
    // The web file is the pin and nothing else (release.yml changes only the FROM line).
    expect(trim($web))->toBe(trim((string) preg_match('/^FROM\s+\S+$/m', $web, $only) ? $only[0] : ''));
    expect($ops)->toContain('CMD ["php", "artisan", "ops:work"]')->toContain('STOPSIGNAL SIGTERM')->toContain('HEALTHCHECK');
})->group('T-OPS-01');

test('T-OPS-01 the image smoke runs the real roles, the web and the ops container of one image and the journey', function () {
    $compose = opsPipelineFile('docker/smoke/compose.yaml');
    $script = opsPipelineFile('docker/smoke/image-smoke.sh');
    $release = opsPipelineFile('.github/workflows/release.yml');

    expect($compose)->toMatch('#postgres@sha256:[0-9a-f]{64}#')->toContain('APP_ENV: production')->toContain('DB_USERNAME: latansajogja_app')
        ->toContain("OPS_CONTAINER: 'true'")->toContain('DB_MIGRATOR_USERNAME: latansajogja_migrator')->toContain('127.0.0.1:8080:8080');
    // Only the ops service carries the ops flag and the migration login.
    [$web, $ops] = explode('  ops:', $compose, 2);
    expect($web)->not->toContain('OPS_CONTAINER')->not->toContain('MIGRATOR')
        ->and($ops)->toContain('OPS_LOCK_FILE: /tmp/latansajogja-ops.lock');

    expect($script)->toContain('database/sql/roles.sql')->toContain('SCHEMA_BEHIND')->toContain('app:migrate --release=')->toContain('app:integrity')
        ->toContain('/version')->toContain('Nothing to migrate')->toContain('docker/smoke/next.Dockerfile')
        ->toContain('org.opencontainers.image.revision')->toContain('AUTORUN_LARAVEL_MIGRATION');
    expect($release)->toContain('image-smoke.sh phase1')->toContain('image-smoke.sh phase2')->toContain('T-DOC-03 Finalkan gives the number');
})->group('T-OPS-01');

test('T-DP-04 the image smoke compares rows and files across a redeploy and across an additive migration, and tears nothing down', function () {
    $script = opsPipelineFile('docker/smoke/image-smoke.sh');

    foreach (['fingerprint', 'before.txt', 'after.txt', 'unhealthy.txt', 'migrated.txt', '--force-recreate', 'additive', 'smoke-next'] as $needle) {
        expect($script)->toContain($needle);
    }
    // The additive migration of the "next" image only adds; the compare ignores the column it adds.
    $migration = opsPipelineFile('docker/smoke/additive-migration.php');
    expect($migration)->toContain('create table smoke_additive')->toContain('add column smoke_note')
        ->not->toMatch('/\b(drop|truncate|delete\s+from|alter\s+column|rename)\b/i');
    // Nothing removes volumes, tears the stack down or prunes (the runner is discarded) and no workflow or helper resets a database.
    foreach (['docker/smoke/compose.yaml', 'docker/release/classify.sh', 'docker/release/revision.sh', ...array_map(fn (string $path) => str_replace(base_path().'/', '', $path), opsPipelineWorkflows())] as $path) {
        expect(opsPipelineCode($path))->not->toMatch('/compose\s+down|down\s+-v|volume\s+(rm|prune)|system\s+prune|migrate:fresh|migrate:reset|migrate:rollback|db:wipe/', $path);
    }
    $smoke = opsPipelineCode('docker/smoke/image-smoke.sh');
    expect($smoke)->not->toMatch('/compose\s+down|down\s+-v|volume\s+(rm|prune)|system\s+prune|migrate:reset|migrate:rollback|db:wipe/');
    // The one reset command the smoke names is a command it expects the web container to REFUSE (the guards of the image).
    expect(collect(explode("\n", $smoke))->filter(fn (string $line) => str_contains($line, 'migrate:fresh'))->values()->all())
        ->toHaveCount(1)->and($smoke)->toContain('if compose exec -T web php artisan $forbidden')->toContain('the web container ran: php artisan');
})->group('T-DP-04');

test('T-OPS-01 no workflow uses pull_request_target, a self-hosted runner or an action that is not pinned by commit SHA', function () {
    foreach (opsPipelineWorkflows() as $file) {
        $text = (string) file_get_contents($file);
        $name = basename($file);

        expect($text)->not->toContain('pull_request_target', $name)->not->toContain('self-hosted', $name);
        preg_match_all('/^\s*(?:-\s+)?uses:\s*(\S+)/m', $text, $uses);
        foreach ($uses[1] as $use) {
            expect($use)->toMatch('#^[\w.-]+/[\w./-]+@[0-9a-f]{40}$#', "{$name}: {$use}");
        }
        // Every checkout leaves no token in the repository's git config.
        expect(substr_count($text, 'actions/checkout@'))->toBe(substr_count($text, 'persist-credentials: false'), $name);
        // Default permissions are read-only, and every job stays inside 15 minutes (the e2e legs of ci.yml are 20; the manual soak job is 25).
        expect($text)->toMatch('/^permissions:\n  contents: read\n/m', $name);
        preg_match_all('/timeout-minutes:\s*(\d+)/', $text, $minutes);
        $limit = match ($name) {
            'ci.yml' => 20,
            'e2e-soak.yml' => 25,
            default => 15,
        };
        foreach ($minutes[1] as $value) {
            expect((int) $value)->toBeLessThanOrEqual($limit, $name);
        }
    }
})->group('T-OPS-01');

test('T-OPS-01 release.yml: the pull request path is read-only and builds and smokes only; publishing is main-only and writes only there', function () {
    $release = opsPipelineFile('.github/workflows/release.yml');

    expect($release)->toContain("paths-ignore: ['deploy/**', 'docs/**']")
        ->toContain("paths: ['Dockerfile', 'deploy/**', '.dockerignore', 'docker/**', '.github/workflows/release.yml']");
    // Write permissions exist in the publish job only, and that job never runs for a pull request.
    $jobs = preg_split('/^  (?=[a-z]+:\n    name:)/m', $release);
    $publish = collect($jobs)->first(fn (string $job) => str_starts_with($job, 'publish:'));
    expect($publish)->not->toBeNull()->and($publish)->toContain('packages: write')->toContain('contents: write')->toContain('statuses: write')
        ->toContain("github.event_name != 'pull_request'")->toContain("github.ref == 'refs/heads/main'");
    expect(substr_count($release, 'packages: write'))->toBe(1)->and(substr_count($release, 'contents: write'))->toBe(1)
        ->and(substr_count($release, 'pull-requests: write'))->toBe(1)->and(substr_count($release, 'statuses: write'))->toBe(1);
    foreach (['build', 'smoke', 'gate'] as $job) {
        $text = collect($jobs)->first(fn (string $block) => str_starts_with($block, "{$job}:"));
        expect($text)->not->toBeNull()->and($text)->not->toContain(': write');
    }
    // The release commit changes only the FROM lines of the two deploy files, and the gate status is posted after every check.
    expect($release)->toContain('deploy/Dockerfile|deploy/ops/Dockerfile')->toContain('context=gate')->toContain('docker/release/classify.sh')
        ->toContain('release/next')->toContain('--name "$ARTIFACT"');
    expect(strpos($release, 'docker push'))->toBeLessThan(strpos($release, 'context=gate'));
})->group('T-OPS-01');

test('T-OPS-01 the revision label is read from the indented image configuration that buildx prints (LJ-022)', function () {
    $sha = 'c0ffee0000000000000000000000000000000001';
    $other = 'feed000000000000000000000000000000000002';
    // `docker buildx imagetools inspect <ref> --format '{{json .Image}}'` prints indented JSON: "key": "value", one per line.
    // The history repeats the LABEL instruction as text; only .config.Labels counts.
    $indented = <<<JSON
    {
      "created": "2026-01-01T00:00:00Z",
      "architecture": "amd64",
      "os": "linux",
      "config": {
        "User": "www-data",
        "Labels": {
          "org.opencontainers.image.revision": "{$sha}",
          "org.opencontainers.image.source": "https://github.com/example/app"
        }
      },
      "history": [
        {
          "created_by": "LABEL org.opencontainers.image.revision={$other}"
        }
      ]
    }
    JSON;
    // The script parses with jq (installed on the CI runner and on GitHub's runners); without jq it reads no revision (fails closed).
    expect((new Process(['jq', '--version']))->run())->toBe(0, 'jq is required to read the revision label');
    $read = function (string $input): array {
        $process = new Process(['bash', base_path('docker/release/revision.sh')]);
        $process->setInput($input);
        $process->run();

        return [$process->getExitCode(), trim($process->getOutput())];
    };

    // The pattern the workflows used never matched this output (no space after the colon), so the approval always failed.
    expect(preg_match('/"org.opencontainers.image.revision":"([0-9a-f]{40})"/', $indented))->toBe(0);
    expect($read($indented))->toBe([0, $sha]);
    expect($read((string) json_encode(json_decode($indented, true))))->toBe([0, $sha]);

    // Anything but a full lowercase SHA in .config.Labels reads as no revision: absent, short, upper case, a command, not JSON.
    $withLabel = fn (?string $value) => (string) json_encode(['config' => ['Labels' => $value === null ? new stdClass : ['org.opencontainers.image.revision' => $value]], 'history' => [['created_by' => "LABEL org.opencontainers.image.revision={$other}"]]], JSON_PRETTY_PRINT);
    $marker = sys_get_temp_dir().'/latansajogja-revision-'.getmypid();
    foreach ([$withLabel(null), $withLabel(substr($sha, 0, 12)), $withLabel(strtoupper($sha)), $withLabel('$(touch '.$marker.')'), 'not json', ''] as $input) {
        expect($read($input))->toBe([1, '']);
    }
    expect(file_exists($marker))->toBeFalse();

    // Every workflow that reads the label of a pinned image goes through the script, and none keeps the old pattern.
    foreach (['release.yml', 'release-approval.yml', 'smoke.yml'] as $name) {
        $text = opsPipelineFile(".github/workflows/{$name}");
        expect($text)->toContain("--format '{{json .Image}}'")->toContain('docker/release/revision.sh')
            ->not->toContain('"org.opencontainers.image.revision":"');
    }
})->group('T-OPS-01');

test('T-OPS-01 the release is classified by its changed paths and counts the migrations it adds', function () {
    $dir = sys_get_temp_dir().'/latansajogja-classify-'.getmypid().'-'.bin2hex(random_bytes(4));
    mkdir($dir);
    $git = function (string ...$args) use ($dir): string {
        $process = new Process(['git', '-c', 'user.name=t', '-c', 'user.email=t@example.test', '-c', 'commit.gpgsign=false', ...$args], $dir);
        $process->mustRun();

        return trim($process->getOutput());
    };
    $commit = function (array $files, string $message) use ($dir, $git): string {
        foreach ($files as $path) {
            @mkdir(dirname("{$dir}/{$path}"), 0775, true);
            file_put_contents("{$dir}/{$path}", $message.microtime());
        }
        $git('add', '-A');
        $git('commit', '-q', '-m', $message);

        return $git('rev-parse', 'HEAD');
    };
    $classify = function (string $from, string $to): array {
        $process = new Process(['bash', base_path('docker/release/classify.sh'), $from, $to], $GLOBALS['opsClassifyDir']);
        $process->mustRun();

        return collect(explode("\n", trim($process->getOutput())))->mapWithKeys(fn (string $line) => [strtok($line, '=') => substr($line, strpos($line, '=') + 1)])->all();
    };
    $GLOBALS['opsClassifyDir'] = $dir;

    try {
        $git('init', '-q', '-b', 'main');
        $base = $commit(['resources/js/app.tsx', 'app/Http/Controllers/HomeController.php'], 'base');

        // Interface-only changes are routine.
        $ui = $commit(['resources/js/pages/home.tsx', 'resources/css/app.css', 'app/Http/Controllers/HomeController.php'], 'ui');
        expect($classify($base, $ui))->toMatchArray(['class' => 'routine', 'reasons' => '', 'migrations' => '0', 'migration_names' => '']);

        // Each of the paths of docs/10 §11 makes a release one that needs the owner's separate authorization.
        foreach ([
            'database/migrations/2030_01_01_000000_add_note.php' => 'database',
            'database/seeders/DemoSeeder.php' => 'database',
            'app/Domain/Stock/Receiving.php' => 'app/Domain',
            'app/Support/DataProtection.php' => 'data-protection guard',
            'app/Ops/Integrity.php' => 'app/Ops',
            'app/Http/Middleware/CompanyScope.php' => 'authentication or authorization',
            'app/Enums/Capability.php' => 'authentication or authorization',
            'config/auth.php' => 'authentication or authorization',
            'contracts/permissions.json' => 'authentication or authorization',
            'deploy/Dockerfile' => 'image and deploy files',
            'Dockerfile' => 'image and deploy files',
            '.github/workflows/ci.yml' => '.github',
        ] as $path => $reason) {
            $changed = $commit([$path], "change {$path}");
            $result = $classify($ui, $changed);
            expect(['path' => $path, 'class' => $result['class'], 'has_reason' => str_contains($result['reasons'], $reason)])
                ->toBe(['path' => $path, 'class' => 'owner-authorization', 'has_reason' => true]);
            $ui = $changed;
        }

        // Migrations are counted by name against the previous release.
        $before = $commit(['docs/readme.md'], 'docs');
        $after = $commit(['database/migrations/2031_01_01_000000_one.php', 'database/migrations/2031_01_01_000001_two.php'], 'two migrations');
        expect($classify($before, $after))->toMatchArray(['class' => 'owner-authorization', 'migrations' => '2',
            'migration_names' => '2031_01_01_000000_one,2031_01_01_000001_two']);

        // The first release has no previous one: everything counts as changed.
        expect($classify('-', $after)['migrations'])->toBe('3')->and($classify('-', $after)['class'])->toBe('owner-authorization');
    } finally {
        unset($GLOBALS['opsClassifyDir']);
        (new Process(['rm', '-rf', $dir]))->run();
    }
})->group('T-OPS-01');

test('T-OPS-01 the classification reads every path as itself: a moved migration and a quoted name need the owner, a quoted migration name stops it', function () {
    $dir = sys_get_temp_dir().'/latansajogja-classify-paths-'.getmypid().'-'.bin2hex(random_bytes(4));
    mkdir($dir);
    $git = function (string ...$args) use ($dir): string {
        $process = new Process(['git', '-c', 'user.name=t', '-c', 'user.email=t@example.test', '-c', 'commit.gpgsign=false', ...$args], $dir);
        $process->mustRun();

        return trim($process->getOutput());
    };
    $write = function (string $path) use ($dir): void {
        @mkdir(dirname("{$dir}/{$path}"), 0775, true);
        file_put_contents("{$dir}/{$path}", '<?php // '.$path.microtime());
    };
    $commit = function (string $message) use ($git): string {
        $git('add', '-A');
        $git('commit', '-q', '-m', $message);

        return $git('rev-parse', 'HEAD');
    };
    $classify = function (string $from, string $to) use ($dir): Process {
        $process = new Process(['bash', base_path('docker/release/classify.sh'), $from, $to], $dir);
        $process->run();

        return $process;
    };
    $fields = fn (Process $p): array => collect(explode("\n", trim($p->getOutput())))->mapWithKeys(fn (string $line) => [strtok($line, '=') => substr($line, strpos($line, '=') + 1)])->all();

    try {
        $git('init', '-q', '-b', 'main');
        $write('database/migrations/2030_01_01_000000_base.php');
        $write('resources/js/app.tsx');
        $base = $commit('base');

        // A migration moved out of database/ is still a database change: its old path counts.
        $git('mv', 'database/migrations/2030_01_01_000000_base.php', 'resources/2030_01_01_000000_base.php');
        $moved = $commit('move');
        expect($fields($classify($base, $moved)))->toMatchArray(['class' => 'owner-authorization', 'reasons' => 'database']);

        // A sensitive path with a quote or a space in its name is read as itself, never skipped as a quoted string.
        $write('database/seeders/Demo "Seeder".php');
        $quoted = $commit('quoted');
        expect($fields($classify($moved, $quoted)))->toMatchArray(['class' => 'owner-authorization', 'reasons' => 'database']);

        // A migration whose name is not a-z, 0-9 and _ stops the classification, so release.yml never reads it.
        $write("database/migrations/2031_01_01_000000_x'\$(touch pwned).php");
        $bad = $commit('bad name');
        $result = $classify($quoted, $bad);
        expect($result->getExitCode())->not->toBe(0)->and($result->getErrorOutput())->toContain('a migration file name')
            ->and(file_exists("{$dir}/pwned"))->toBeFalse();
    } finally {
        (new Process(['rm', '-rf', $dir]))->run();
    }
})->group('T-OPS-01');

test('T-OPS-01 release.yml reads the classification as data', function () {
    foreach (['.github/workflows/release.yml', '.github/workflows/release-approval.yml'] as $path) {
        $code = opsPipelineCode($path);
        expect(preg_match('/(^|[\s;&|(])eval\s/m', $code))->toBe(0, $path)
            ->and($code)->toContain("while IFS='=' read -r key value")->toContain('classify.sh printed an unknown key');
    }
})->group('T-OPS-01');

test('T-DP-04 merging the release pull request is the only path to production: GitHub holds no Coolify token and no deploy workflow', function () {
    // COMMON-STANDARD §12.4: Coolify's GitHub App source deploys deploy/** on main; no deployment secret or token in GitHub.
    expect(file_exists(base_path('.github/workflows/deploy.yml')))->toBeFalse()
        ->and(file_exists(base_path('docker/release/coolify.sh')))->toBeFalse();
    foreach ([...opsPipelineWorkflows(), ...(glob(base_path('docker/release/*')) ?: [])] as $file) {
        $text = (string) file_get_contents($file);
        expect($text)->not->toMatch('/coolify[_-]?(token|url|api)|COOLIFY_|\$\{\{\s*secrets\.|environment:\s*production|\/api\/v1\/deploy/i', basename($file));
    }
    // Only ci.yml and e2e-soak.yml run artisan (against their own disposable databases); no release workflow reaches production with it.
    foreach (opsPipelineWorkflows() as $file) {
        if (! in_array(basename($file), ['ci.yml', 'e2e-soak.yml'], true)) {
            expect(str_contains((string) file_get_contents($file), 'artisan'))->toBeFalse(basename($file));
        }
    }
})->group('T-DP-04');

test('T-DP-04 e2e-soak.yml runs on workflow_dispatch only against disposable databases with setup separated via --no-deps', function () {
    $soak = opsPipelineFile('.github/workflows/e2e-soak.yml');

    expect($soak)->toContain('workflow_dispatch:')
        ->not->toContain('push:')
        ->not->toContain('pull_request:')
        ->not->toContain('schedule:')
        ->not->toContain(': write')
        ->toContain("DB_DISPOSABLE: 'true'")
        ->toContain('--project=setup')
        ->toContain('--no-deps')
        ->toContain('--grep "T-UI-04 J2 and J3 with the keyboard only"')
        ->toContain('--repeat-each=')
        ->toContain('tests/e2e/accessibility.spec.ts');
})->group('T-DP-04');

test('T-DP-04 a release with migrations keeps the gate pending until the owner labels this release, re-checked when a label changes', function () {
    $release = opsPipelineFile('.github/workflows/release.yml');
    [, $tail] = explode('A release that adds migrations stays pending', $release, 2);
    expect($tail)->toContain('migration-approved-${GITHUB_SHA:0:12}')->toContain('state=pending')->toContain('-f state="$state" -f context=gate');
    expect(strpos($tail, 'state=pending'))->toBeLessThan(strpos($tail, 'context=gate'));

    $approval = opsPipelineFile('.github/workflows/release-approval.yml');
    $code = opsPipelineCode('.github/workflows/release-approval.yml');
    // Only a label change of this repository's release branch starts it; it holds no secret and writes only the commit status.
    expect($approval)->toContain('types: [labeled, unlabeled]')->toContain("github.event.pull_request.head.ref == 'release/next'")
        ->toContain('github.event.pull_request.head.repo.full_name == github.repository')->toContain('statuses: write')
        ->and(substr_count($approval, ': write'))->toBe(1)->and($code)->not->toContain('workflow_dispatch')->not->toContain('git push');
    // It re-checks what release.yml checked: one digest in both pins, the released commit on main, only the pins changed, the image
    // built from it, its ci gate green; and success with migrations only with the label naming this release.
    expect($code)->toContain('must pin the same digest')->toContain('merge-base --is-ancestor "$version" origin/main')
        ->toContain('deploy/Dockerfile|deploy/ops/Dockerfile')->toContain('was not built from')->toContain('check_name=gate')
        ->toContain('docker/release/classify.sh')->toContain('approval="migration-approved-${version:0:12}"')->toContain('grep -qxF "$approval"')
        ->toContain('post pending');
})->group('T-DP-04');

test('T-OPS-01 release-approval.yml verifies via the issue timeline that the repository owner applied the approval label', function () {
    $approval = opsPipelineFile('.github/workflows/release-approval.yml');
    $code = opsPipelineCode('.github/workflows/release-approval.yml');

    expect($approval)->toContain('issues: read')
        ->and($code)->toContain('OWNER: ${{ github.repository_owner }}')
        ->toContain('issues/$NUMBER/timeline')
        ->toContain('"$approver" = "$OWNER"');

    // Verify the exact jq timeline filter rejects a label applied by a collaborator and accepts only the owner as final actor.
    expect(preg_match("/jq -r --arg label \"\\\$approval\" '([^']+)'/", $code, $match))->toBe(1);
    $filter = $match[1];
    $runFilter = function (array $pages, string $label) use ($filter): string {
        $process = new Process(['jq', '-r', '--arg', 'label', $label, $filter]);
        $process->setInput((string) json_encode($pages, JSON_THROW_ON_ERROR));
        $process->mustRun();

        return trim($process->getOutput());
    };
    $label = 'migration-approved-c0ffee000000';

    // Collaborator labeled it: must NOT match owner.
    expect($runFilter([[['event' => 'labeled', 'label' => ['name' => $label], 'actor' => ['login' => 'collaborator']]]], $label))
        ->toBe('collaborator');
    // Owner labeled it: matches owner.
    expect($runFilter([[['event' => 'labeled', 'label' => ['name' => $label], 'actor' => ['login' => 'yusufarst']]]], $label))
        ->toBe('yusufarst');
    // Collaborator labeled it, owner unlabeled and re-labeled on page 2: final actor is owner.
    expect($runFilter([
        [
            ['event' => 'labeled', 'label' => ['name' => $label], 'actor' => ['login' => 'collaborator']],
            ['event' => 'unlabeled', 'label' => ['name' => $label], 'actor' => ['login' => 'yusufarst']],
        ],
        [
            ['event' => 'labeled', 'label' => ['name' => $label], 'actor' => ['login' => 'yusufarst']],
        ],
    ], $label))->toBe('yusufarst');
    // Owner labeled it, then someone unlabeled it: returns empty string so gate stays pending.
    expect($runFilter([[
        ['event' => 'labeled', 'label' => ['name' => $label], 'actor' => ['login' => 'yusufarst']],
        ['event' => 'unlabeled', 'label' => ['name' => $label], 'actor' => ['login' => 'collaborator']],
    ]], $label))->toBe('');
})->group('T-OPS-01');

test('T-OPS-04 smoke.yml is read-only: it holds no secret, posts nothing, and checks the live app as the gate lists', function () {
    $smoke = opsPipelineFile('.github/workflows/smoke.yml');

    expect($smoke)->not->toContain('secrets.')->not->toContain('-X POST')->not->toContain('--data')->not->toContain('db:seed')
        ->not->toContain(': write')->toContain("paths: ['deploy/**']")->toContain('workflow_dispatch');
    foreach ([
        '/version', '"$APP_URL/up"', '/login', 'strict-transport-security', 'cookie Secure', 'cookie HttpOnly', 'SameSite=Lax', 'host-only',
        'HTTP redirects to HTTPS', 'TLS certificate valid for at least 14 days', 'no debug output', '$SIBLING_UP', 'seq 1 85',
    ] as $check) {
        expect($smoke)->toContain($check);
    }
    expect($smoke)->toContain('SIBLING_UP: https://kasir.latansajogja.co.id/up')->toContain('APP_URL: https://app.latansajogja.co.id');
})->group('T-OPS-04');

test('T-OPS-04 under Basic Auth smoke.yml checks only the edge, reports G-07 and G-08 as not verified, and never passes an app check on 401', function () {
    $smoke = opsPipelineFile('.github/workflows/smoke.yml');

    // The restriction is a 401 with a Basic challenge; the app checks and the version wait then do not run, and no step
    // treats a 401 as a passed application check.
    expect($smoke)->toContain('[ "$code" = 401 ] && grep -qi \'^www-authenticate: basic\'')
        ->toContain('if: ${{ steps.release.outputs.released == \'true\' && steps.access.outputs.app != \'true\' }}')
        ->toContain('if: ${{ steps.release.outputs.released == \'true\' && steps.access.outputs.app == \'true\' }}')
        ->toContain('NOT VERIFIED: G-07 application checks')->toContain('NOT VERIFIED: G-08 baseline')
        ->toContain('the ops:smoke command')->toContain('restriction holds: $path refuses an anonymous request')
        ->toContain('HTTP redirects to HTTPS')->toContain('TLS certificate trusted for $host')
        ->and(substr_count($smoke, 'TLS certificate valid for at least 14 days'))->toBe(2)
        ->and(substr_count($smoke, 'HTTP redirects to HTTPS'))->toBe(2);
    // The application checks themselves stay as they were for an unrestricted site (go-live path unchanged).
    expect($smoke)->toContain('check "/up 200 (got $up)" \'[ "$up" = 200 ]\'')->toContain('[ "$login" = 200 ]')
        ->toContain('[ "$code" = 200 ] || { echo "::error::Kasir Latansa /up answered $code"; exit 1; }');
    // No credential reaches GitHub: no workflow names a smoke credential or a secret.
    foreach (glob(base_path('.github/workflows/*.yml')) as $workflow) {
        expect(file_get_contents($workflow))->not->toContain('SMOKE_BASIC_AUTH')->not->toContain('SMOKE_SIBLING_BASIC_AUTH');
    }
    expect($smoke)->not->toContain('secrets.')->not->toContain('--user')->not->toContain(' -u ');
    // The worker's variables exist only as empty placeholders.
    $example = file_get_contents(base_path('.env.example'));
    expect($example)->toMatch('/^SMOKE_BASIC_AUTH=$/m')->toMatch('/^SMOKE_SIBLING_BASIC_AUTH=$/m');
})->group('T-OPS-04');
