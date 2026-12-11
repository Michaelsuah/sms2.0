<?php

declare(strict_types=1);
use Symfony\Component\Finder\Finder;

// Prompt 03: guards that keep the quality gates themselves from drifting or being weakened quietly
// (SEC-07, OPS-02, §18.5; protocol rule "never skip or weaken a test").

function repoFile(string $relativePath): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/'.$relativePath);
}

/** Job names that branch protection requires (docs/engineering/branch-protection.md, between the markers). */
function requiredCheckNames(): array
{
    preg_match('/<!-- required-checks:start -->(.*?)<!-- required-checks:end -->/s', repoFile('docs/engineering/branch-protection.md'), $m);
    preg_match_all('/^\| `([^`]+)` \|/m', $m[1] ?? '', $names);

    return $names[1];
}

test('the Playwright container matches @playwright/test exactly and is pinned by digest', function () {
    $version = json_decode(repoFile('package.json'), true)['devDependencies']['@playwright/test'];

    expect($version)->toMatch('/^\d+\.\d+\.\d+$/')
        ->and(repoFile('compose.test.yaml'))
        ->toMatch('/image: mcr\.microsoft\.com\/playwright:v'.preg_quote($version, '/').'-noble@sha256:[0-9a-f]{64}\n/');
});

test('scanner images are pinned to exact versions and digests', function () {
    expect(repoFile('scripts/scanner-versions.env'))
        ->toMatch('/^GITLEAKS_IMAGE=zricethezav\/gitleaks:v\d+\.\d+\.\d+@sha256:[0-9a-f]{64}$/m')
        ->toMatch('/^TRIVY_IMAGE=aquasec\/trivy:\d+\.\d+\.\d+@sha256:[0-9a-f]{64}$/m');
});

test('the app image base images are pinned by version and digest', function () {
    preg_match_all('/^FROM (\S+)/m', repoFile('docker/php/Dockerfile'), $from);
    $external = array_values(array_filter($from[1], fn (string $image) => $image !== 'base'));

    expect($external)->toHaveCount(2)
        ->each->toMatch('/^[a-z0-9.\/-]+:\d+\.\d+\.\d+[a-z0-9.-]*@sha256:[0-9a-f]{64}$/');
});

test('findings cannot be silenced outside .trivyignore (no inline or side-channel suppressions)', function () {
    $root = dirname(__DIR__, 3);
    // Assembled so that this file does not contain the markers it looks for.
    $markers = ['trivy'.':ignore', 'gitleaks'.':allow'];
    $found = [];

    $files = Finder::create()->files()->ignoreDotFiles(false)->in($root)
        ->exclude(['vendor', 'node_modules', '.git', 'storage', 'public', '.cache', 'docs/evidence', 'docs/reviews', 'planning/tool-assessment'])
        ->notPath('#^docker/secrets/#')->notName(['.e'.'nv', '*.docx'])->size('< 2M');

    foreach ($files as $file) {
        foreach ($markers as $marker) {
            if (str_contains($file->getContents(), $marker)) {
                $found[] = "{$file->getRelativePathname()}: {$marker}";
            }
        }
    }

    expect($found)->toBe([])
        ->and("{$root}/.gitleaksignore")->not->toBeFile()
        ->and("{$root}/.trivyignore.yaml")->not->toBeFile()
        ->and("{$root}/trivy.yaml")->not->toBeFile()
        ->and(repoFile('.npmrc'))->toBe("ignore-scripts=true\naudit=true\n");

    // Composer audit: the only suppression allowed is the frozen list AfroLandTech decided in N17-15 (two advisories
    // published with ranges that match every laravel/framework version). Any other ID, any other audit setting, or a
    // reason that does not cite the decision fails here.
    $audit = json_decode(repoFile('composer.json'), true)['config']['audit'] ?? [];
    expect(array_keys($audit))->toBe(['ignore'])
        ->and(array_keys($audit['ignore']))->toBe(['PKSA-4hy6-m98j-dz9f', 'PKSA-8qx3-n5y5-vvnd'])
        ->and($audit['ignore'])->each->toBeString()->toContain('N17-15');
});

test('the Gitleaks configuration uses every default rule and only the two frozen, exact allowlists', function () {
    $config = repoFile('.gitleaks.toml');

    // Frozen (see the procedure at the top of .gitleaks.toml): two false positives already in main's history, commit
    // 5d416b3 (Prompt 11 test placeholder, base64 of {"iv":"not-ours"}) and commit d131200 (Prompt 18 sample web-push
    // auth value; AfroLandTech decision N18-6). Exact value AND exact file each, nothing wider.
    expect($config)->toContain("[extend]\nuseDefault = true")
        ->not->toMatch('/^\s*disabledRules/m')
        ->not->toMatch('/^\s*\[allowlist\]/m')
        ->and(preg_match_all('/^\s*\[\[allowlists\]\]/m', $config))->toBe(2)
        ->and($config)->toContain("condition = \"AND\"\nregexTarget = \"secret\"\nregexes = ['''^eyJpdiI6Im5vdC1vdXJzIn0=$''']\npaths = ['''^tests/Acceptance/Prompt11/Ac2RestoreVerificationTest\\.php$''']")
        ->and($config)->toContain("condition = \"AND\"\nregexTarget = \"secret\"\nregexes = ['''^tBHItJI5svbpez7KI4CCXg$''']\npaths = ['''^tests/Feature/Notifications/ReviewFindingsTest\\.php$''']")
        ->and(substr_count($config, 'regexes = '))->toBe(2)
        ->and(substr_count($config, 'paths = '))->toBe(2)
        ->and(substr_count($config, 'stopwords'))->toBe(0);
});

test('every Trivy exception has a reason, an acceptance and an expiry at most 90 days ahead', function () {
    $lines = explode("\n", repoFile('.trivyignore'));
    $problems = [];

    foreach ($lines as $i => $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $previous = trim($lines[$i - 1] ?? '');
        if (! preg_match('/^\S+ exp:(\d{4}-\d{2}-\d{2})$/', $line, $m)) {
            $problems[] = 'line '.($i + 1).': missing exp:YYYY-MM-DD';

            continue;
        }
        if (strtotime($m[1]) > strtotime('+90 days')) {
            $problems[] = 'line '.($i + 1).': expiry more than 90 days ahead';
        }
        if (! preg_match('/^# .+: .+\. Accepted by .+, \d{4}-\d{2}-\d{2}\.$/', $previous)) {
            $problems[] = 'line '.($i + 1).': the comment line above must give target, reason, who accepted it and when';
        }
    }

    expect($problems)->toBe([]);
});

describe('the CI workflow', function () {
    beforeEach(function () {
        $this->workflow = repoFile('.github/workflows/ci.yml');
    });

    test('runs every required check as a job', function () {
        preg_match_all('/^    name: (.+)$/m', $this->workflow, $jobNames);

        expect(requiredCheckNames())->not->toBeEmpty()
            ->and(array_diff(requiredCheckNames(), $jobNames[1]))->toBe([]);
    });

    test('pins every third-party action to a full commit SHA', function () {
        preg_match_all('/uses:\s*([^\s#]+)/', $this->workflow.repoFile('.github/actions/setup-stack/action.yml'), $uses);
        $unpinned = array_filter($uses[1], fn (string $use) => ! str_starts_with($use, './') && ! preg_match('/@[0-9a-f]{40}$/', $use));

        expect($uses[1])->not->toBeEmpty()->and(array_values($unpinned))->toBe([]);
    });

    test('has read-only permissions, no secrets, no privileged trigger and no deployment', function () {
        expect($this->workflow)->toMatch('/^permissions:\n  contents: read$/m')
            ->not->toMatch('/\$\{\{\s*secrets\./')
            ->not->toContain('pull_request_target')
            ->not->toMatch('/^\s+environment:/m')
            ->not->toMatch('/^  [a-z0-9_-]*deploy[a-z0-9_-]*:/mi')
            ->not->toContain('write-all');
    });

    test('runs the isolation group as its own step', function () {
        expect($this->workflow)->toContain('run: make isolation');
    });

    test('runs the documented scanners and the dependency policy', function () {
        expect($this->workflow)
            ->toContain('scripts/scan.sh gitleaks')
            ->toContain('scripts/scan.sh trivy')
            ->toContain('scripts/scan.sh audit')
            ->toContain('make deps-policy')
            ->toContain('make docs-integrity')
            ->toContain('make test-hooks')
            ->toContain('make e2e');
    });
});

test('the Trivy gate fails on HIGH and CRITICAL with exceptions only from .trivyignore', function () {
    expect(repoFile('scripts/scan.sh'))
        ->toContain('--severity HIGH,CRITICAL --exit-code 1 --ignorefile /src/.trivyignore')
        ->not->toContain('--ignore-unfixed');
});
