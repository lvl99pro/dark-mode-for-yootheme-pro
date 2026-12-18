<?php

declare(strict_types=1);

use DarkMode\ColorRemap;
use DarkMode\ContrastReport;
use DarkMode\CssDiff;
use DarkMode\CssUrls;
use DarkMode\HeadTags;
use DarkMode\InvalidSheet;
use DarkMode\Scheme;
use DarkMode\SheetStore;
use DarkMode\SheetValidator;
use DarkMode\State;

const LOGO = ['href' => '/assets/logo.css', 'version' => 'abc'];
const SHEET = "/* YOOtheme Pro v5.0.58 compiled on 2026-12-10T00:00:00+00:00 */\nhtml{background:#fff}";

/**
 * Rules both styles share, as in a real YOOtheme sheet (about 500 KB, mostly not colour): without
 * them the lightweight diff of a two-rule test sheet would not be smaller, and buildDiff refuses that.
 */
function sharedRules(): string
{
    $css = '';
    for ($i = 0; $i < 200; ++$i) {
        $css .= ".uk-shared-{$i}{margin:{$i}px;padding:" . ($i % 7) . "px;display:block}";
    }

    return $css;
}

function tempDir(): string
{
    $dir = sys_get_temp_dir() . '/darkmode-test-' . bin2hex(random_bytes(4));
    mkdir($dir . '/css', 0o755, true);

    return $dir;
}

function removeDir(string $dir): void
{
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}

function state(Scheme $base = Scheme::Light, ?string $alt = null, ?string $baseHash = null): State
{
    $alt ??= str_repeat('a', 64);

    return new State($base, 1, 'master-gt:dark-blue', '2026-12-10T00:00:00+00:00', $alt, $baseHash ?? $alt, false);
}

describe('Scheme', function () {
    it('pairs light and dark', function () {
        expect(Scheme::Light->opposite())->toBe(Scheme::Dark)
            ->and(Scheme::Dark->opposite())->toBe(Scheme::Light)
            ->and(Scheme::Dark->mediaQuery())->toBe('(prefers-color-scheme: dark)');
    });

    it('falls back to light for unknown input', function (mixed $input) {
        expect(Scheme::fromInput($input))->toBe(Scheme::Light);
    })->with(['null' => [null], 'empty' => [''], 'uppercase' => ['DARK'], 'auto' => ['auto'], 'int' => [1], 'array' => [['dark']]]);
});

describe('SheetValidator', function () {
    it('accepts a YOOtheme-compiled sheet', function () {
        SheetValidator::validate(SHEET);
        expect(true)->toBeTrue();
    });

    it('rejects unusable sheets', function (string $css, string $message) {
        expect(fn() => SheetValidator::validate($css))->toThrow(InvalidSheet::class, $message);
    })->with([
        'empty' => ['', 'empty'],
        'no header' => ['html{color:red}', 'header comment missing'],
        'style break-out' => [SHEET . '</style><script>x()</script>', 'markup'],
        'script tag' => [SHEET . '<SCRIPT>', 'markup'],
        'too large' => [SHEET . str_repeat(' ', SheetValidator::MAX_BYTES), 'larger than'],
    ]);

    it('checks posted customizer CSS before any header is added', function (string $css, ?string $message) {
        $check = fn() => SheetValidator::validatePosted($css);
        $message === null ? expect($check)->not->toThrow(InvalidSheet::class) : expect($check)->toThrow(InvalidSheet::class, $message);
    })->with([
        'compiled body' => ['html{color:red}', null],
        'blank' => ["  \n", 'empty'],
        'forged header' => [SHEET, 'compiled-file header'],
        'markup' => ['html{}</style><script>x()</script>', 'markup'],
        'too large' => [str_repeat('a', SheetValidator::MAX_BYTES + 1), 'larger than'],
    ]);
});

describe('SheetValidator fonts', function () {
    it('refuses a sheet that would make visitors load fonts from Google', function (string $css) {
        expect(fn() => SheetValidator::validateLocalFonts(SHEET . $css))->toThrow(InvalidSheet::class, 'Google Fonts');
    })->with([
        'YOOtheme @import' => ['@import url(https://fonts.googleapis.com/css2?family=Inter);'],
        'quoted @import' => ["@import url('https://fonts.googleapis.com/css?family=Roboto');"],
        'font file' => ["@font-face{src:url(https://fonts.gstatic.com/s/inter/v1/a.woff2) format('woff2')}"],
    ]);

    it('accepts local fonts', function () {
        SheetValidator::validateLocalFonts(SHEET . "@font-face{src:url(../fonts/inter-a.woff2) format('woff2')}");
        expect(true)->toBeTrue();
    });
});

describe('State', function () {
    it('round-trips through the option array', function () {
        $s = state(Scheme::Dark);
        expect(State::fromArray($s->toArray()))->toEqual($s)
            ->and($s->alt())->toBe(Scheme::Light)
            ->and($s->version())->toBe('aaaaaaaa');
    });

    it('treats malformed options as absent', function (mixed $data) {
        expect(State::fromArray($data))->toBeNull();
    })->with([
        'false (no option)' => [false],
        'string' => ['x'],
        'bad hash' => [['alt_hash' => 'zz', 'base_hash_at_capture' => str_repeat('a', 64), 'theme_id' => 1]],
        'theme id as string' => [['alt_hash' => str_repeat('a', 64), 'base_hash_at_capture' => str_repeat('a', 64), 'theme_id' => '1']],
    ]);

    it('reports the pending switch-back, pairs once, then reports staleness', function () {
        [$a, $b, $c] = [str_repeat('a', 64), str_repeat('b', 64), str_repeat('c', 64)];
        $s = state(alt: $a);
        expect($s->isSameAsBase($a))->toBeTrue()
            ->and($s->isPaired())->toBeFalse()
            // switched back, not paired yet: no false "saved again" warning
            ->and($s->isStale($b))->toBeFalse()
            ->and($s->pairWith($a))->toBeNull();

        $paired = $s->pairWith($b);
        expect($paired?->isPaired())->toBeTrue()
            ->and($paired?->baseHashAtCapture)->toBe($b)
            ->and($paired?->pairWith($c))->toBeNull()
            ->and($paired?->isStale($b))->toBeFalse()
            ->and($paired?->isStale($c))->toBeTrue();
    });

    it('versions the lightweight sheet by both hashes', function () {
        $full = state(alt: str_repeat('a', 64), baseHash: str_repeat('b', 64));
        $light = $full->with(lightweight: true);

        expect($full->version())->toBe('aaaaaaaa')
            ->and($light->version())->not->toBe('aaaaaaaa')
            ->and($light->with(baseHash: str_repeat('c', 64))->version())->not->toBe($light->version())
            ->and(State::fromArray($light->toArray())?->lightweight)->toBeTrue()
            ->and(State::fromArray($full->toArray())?->lightweight)->toBeFalse();
    });
});

describe('SheetStore', function () {
    beforeEach(function () {
        $this->dir = tempDir();
        $this->store = new SheetStore($this->dir . '/css', $this->dir . '/uploads/darkmode', 'https://example.test/uploads/darkmode/', '/wp-content/themes/yootheme/css');
    });
    afterEach(fn() => removeDir($this->dir));

    it('copies the compiled sheet and its RTL twin', function () {
        file_put_contents($this->dir . '/css/theme.1.css', SHEET);
        file_put_contents($this->dir . '/css/theme.1.rtl.css', SHEET . '/*rtl*/');

        $state = $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable('2026-12-10T12:00:00Z'));

        expect(file_get_contents($this->store->altPath(1)))->toBe(SHEET)
            ->and(file_get_contents($this->store->altPath(1, true)))->toBe(SHEET . '/*rtl*/')
            ->and($state->hasRtl)->toBeTrue()
            ->and($state->altHash)->toBe(hash('sha256', SHEET))
            ->and($state->capturedAt)->toBe('2026-12-10T12:00:00+00:00')
            ->and($this->store->has($state))->toBeTrue()
            ->and($this->store->altUrl(1, true))->toBe('https://example.test/uploads/darkmode/theme.1.alt.rtl.css')
            ->and(glob($this->dir . '/uploads/darkmode/*.tmp'))->toBe([]);
    });

    it('refuses to capture or generate from a sheet that still links Google Fonts', function () {
        file_put_contents($this->dir . '/css/theme.1.css', SHEET . '@import url(https://fonts.googleapis.com/css2?family=Inter);');

        expect(fn() => $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable()))->toThrow(InvalidSheet::class, 'Google Fonts')
            ->and(fn() => $this->store->generate(1, new DateTimeImmutable()))->toThrow(InvalidSheet::class, 'Google Fonts')
            ->and(is_file($this->store->altPath(1)))->toBeFalse();
    });

    it('rewrites relative font and image URLs, keeping the hash of the original sheet', function () {
        $css = SHEET . "@font-face{src:url(../fonts/a.woff2) format('woff2')}.m{background:url(\"../vendor/m.svg\")}";
        file_put_contents($this->dir . '/css/theme.1.css', $css);

        $state = $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable());
        $copy = (string) file_get_contents($this->store->altPath(1));

        expect($copy)->toContain('url(/wp-content/themes/yootheme/css/../fonts/a.woff2)')
            ->and($copy)->toContain('url("/wp-content/themes/yootheme/css/../vendor/m.svg")')
            ->and($state->altHash)->toBe(hash('sha256', $css))
            ->and($state->isSameAsBase(hash('sha256', $css)))->toBeTrue();
    });

    it('captures a sheet compiled in the customizer, paired at once with the main style on disk', function () {
        $main = SHEET . '.uk-card{color:#222}';
        file_put_contents($this->dir . '/css/theme.1.css', $main);
        file_put_contents($this->dir . '/css/theme.1.rtl.css', $main); // YOOtheme always writes both
        $dark = SHEET . '.uk-card{color:#fff}@font-face{src:url(../fonts/a.woff2)}';

        $state = $this->store->captureCompiled(1, Scheme::Light, 'Fuse - Dark Yellow', $dark, $dark . '/*rtl*/', new DateTimeImmutable('2026-12-11T10:00:00Z'));

        expect($state->isPaired())->toBeTrue()
            ->and($state->baseHashAtCapture)->toBe(hash('sha256', $main))
            ->and($state->isSameAsBase(hash('sha256', $main)))->toBeFalse()
            ->and($state->isStale(hash('sha256', $main)))->toBeFalse()
            ->and($state->style)->toBe('Fuse - Dark Yellow')
            ->and($state->hasRtl)->toBeTrue()
            ->and(file_get_contents($this->store->altPath(1)))->toContain('url(/wp-content/themes/yootheme/css/../fonts/a.woff2)')
            ->and(file_get_contents($this->store->altPath(1, true)))->toEndWith('/*rtl*/')
            ->and(file_get_contents($this->dir . '/css/theme.1.css'))->toBe($main);

        // Lightweight mode works straight away: no switch-back to wait for.
        expect($this->store->buildDiff($state)->lightweight)->toBeTrue();
    });

    it('refuses a compiled sheet without the YOOtheme header, and keeps the previous capture', function () {
        file_put_contents($this->dir . '/css/theme.1.css', SHEET);
        $this->store->captureCompiled(1, Scheme::Light, 'a', SHEET . '.a{color:#fff}', null, new DateTimeImmutable());

        expect(fn() => $this->store->captureCompiled(1, Scheme::Light, 'b', '.a{color:#000}', null, new DateTimeImmutable()))
            ->toThrow(InvalidSheet::class, 'header comment missing')
            ->and(file_get_contents($this->store->altPath(1)))->toBe(SHEET . '.a{color:#fff}')
            ->and(is_file($this->store->altPath(1, true)))->toBeFalse();
    });

    it('generates the opposite scheme from the main style, paired at once', function () {
        $main = SHEET . sharedRules() . '.uk-card{color:#666;background:#f8f8f8}';
        file_put_contents($this->dir . '/css/theme.1.css', $main);
        file_put_contents($this->dir . '/css/theme.1.rtl.css', $main . '/*rtl*/');

        $state = $this->store->generate(1, new DateTimeImmutable('2026-12-11T12:00:00Z'));
        $alt = (string) file_get_contents($this->store->altPath(1));

        expect($state->base)->toBe(Scheme::Light)
            ->and($state->isGenerated())->toBeTrue()
            ->and($state->isPaired())->toBeTrue()
            ->and($state->baseHashAtCapture)->toBe(hash('sha256', $main))
            ->and($state->hasRtl)->toBeTrue()
            ->and($alt)->toStartWith('/* YOOtheme Pro v')
            ->and($alt)->not->toContain('background:#fff}')
            ->and($alt)->not->toContain('#f8f8f8')
            ->and(file_get_contents($this->dir . '/css/theme.1.css'))->toBe($main)
            ->and($this->store->buildDiff($state)->lightweight)->toBeTrue();
    });

    it('checks the contrast of the alternate sheet against the main one', function () {
        $dir = dirname(__DIR__) . '/fixtures';
        file_put_contents($this->dir . '/css/theme.1.css', SHEET . file_get_contents("{$dir}/contrast-main.css"));
        $state = $this->store->captureCompiled(1, Scheme::Light, 'Dark', SHEET . file_get_contents("{$dir}/contrast-alt.css"), null, new DateTimeImmutable());

        $report = $this->store->contrast($state, 3);

        expect($report['total'])->toBeGreaterThan(3)
            ->and($report['groups'])->toHaveCount(3)
            ->and($report['groups'][0]['ratio'])->toBeLessThanOrEqual($report['groups'][1]['ratio'])
            ->and($report['groups'][0]['examples'])->not->toBeEmpty();
    });

    it('refuses a contrast check while the main style is still the captured one', function () {
        file_put_contents($this->dir . '/css/theme.1.css', SHEET);
        $state = $this->store->capture(1, Scheme::Light, 'Dark', new DateTimeImmutable());

        expect(fn() => $this->store->contrast($state))->toThrow(InvalidSheet::class, 'still the captured one');
    });

    it('generates a light scheme for a dark main style', function () {
        file_put_contents($this->dir . '/css/theme.1.css', str_replace('#fff', '#121212', SHEET) . '.a{color:#ddd}');

        $state = $this->store->generate(1, new DateTimeImmutable());

        expect($state->base)->toBe(Scheme::Dark)
            ->and($state->alt())->toBe(Scheme::Light)
            ->and($state->hasRtl)->toBeFalse();
    });

    it('drops a stale RTL copy when the theme has none any more', function () {
        file_put_contents($this->dir . '/css/theme.1.css', SHEET);
        file_put_contents($this->dir . '/css/theme.1.rtl.css', SHEET);
        $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable());
        unlink($this->dir . '/css/theme.1.rtl.css');

        $state = $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable());

        expect($state->hasRtl)->toBeFalse()->and(is_file($this->store->altPath(1, true)))->toBeFalse();
    });

    it('refuses a missing or foreign sheet and writes nothing', function () {
        expect(fn() => $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable()))
            ->toThrow(InvalidSheet::class, 'Save a style in the customizer first');

        file_put_contents($this->dir . '/css/theme.1.css', 'html{}');
        expect(fn() => $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable()))
            ->toThrow(InvalidSheet::class)
            ->and(is_dir($this->dir . '/uploads/darkmode'))->toBeFalse();
    });

    it('builds the lightweight diff after the switch-back, and drops it', function () {
        $dark = SHEET . sharedRules() . "\n.uk-card{color:#fff;padding:20px}\n";
        $light = SHEET . sharedRules() . "\n.uk-card{color:#222;padding:20px}\n";
        file_put_contents($this->dir . '/css/theme.1.css', $dark);
        $state = $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable());

        expect(fn() => $this->store->buildDiff($state))->toThrow(InvalidSheet::class, 'Switch the customizer back');

        file_put_contents($this->dir . '/css/theme.1.css', $light);
        $built = $this->store->buildDiff($state);
        $diff = (string) file_get_contents($this->store->diffPath(1));

        expect($built->lightweight)->toBeTrue()
            ->and($built->baseHashAtCapture)->toBe(hash('sha256', $light))
            ->and($this->store->usesDiff($built))->toBeTrue()
            ->and($this->store->sheetUrl($built))->toBe('https://example.test/uploads/darkmode/theme.1.alt.diff.css')
            ->and($diff)->toContain('html:not([data-color-scheme="light"]) .uk-card{color:#fff}')
            ->and($diff)->not->toContain('padding');

        $full = $this->store->dropDiff($built);
        expect($full->lightweight)->toBeFalse()
            ->and(is_file($this->store->diffPath(1)))->toBeFalse()
            ->and($this->store->sheetUrl($full))->toBe('https://example.test/uploads/darkmode/theme.1.alt.css');
    });

    it('falls back to the full sheet when the diff file is missing, and a re-capture drops it', function () {
        file_put_contents($this->dir . '/css/theme.1.css', SHEET . sharedRules() . '.a{color:#fff}');
        $state = $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable());
        file_put_contents($this->dir . '/css/theme.1.css', SHEET . sharedRules() . '.a{color:#000}');
        $built = $this->store->buildDiff($state);

        $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable());
        expect(is_file($this->store->diffPath(1)))->toBeFalse()
            ->and($this->store->usesDiff($built))->toBeFalse()
            ->and($this->store->sheetUrl($built))->toEndWith('/theme.1.alt.css');
    });

    it('builds the RTL diff too, and serves it for RTL pages', function () {
        foreach (['', '.rtl'] as $suffix) {
            file_put_contents($this->dir . "/css/theme.1{$suffix}.css", SHEET . sharedRules() . ".a{color:#fff}/*{$suffix}*/");
        }
        $state = $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable());
        file_put_contents($this->dir . '/css/theme.1.css', SHEET . sharedRules() . '.a{color:#000}');
        file_put_contents($this->dir . '/css/theme.1.rtl.css', SHEET . sharedRules() . '.a{color:#111}');

        $built = $this->store->buildDiff($state);

        expect(file_get_contents($this->store->diffPath(1, true)))->toContain('.a{color:#fff}')
            ->and($this->store->sheetUrl($built, true))->toEndWith('/theme.1.alt.diff.rtl.css');

        unlink($this->store->diffPath(1, true));
        expect($this->store->usesDiff($built))->toBeFalse();
    });

    it('refuses a lightweight sheet that would not transfer less than the full one', function () {
        file_put_contents($this->dir . '/css/theme.1.css', SHEET . '.a{color:#fff}');
        $state = $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable());
        file_put_contents($this->dir . '/css/theme.1.css', SHEET . '.a{color:#000}');

        expect(fn() => $this->store->buildDiff($state))->toThrow(InvalidSheet::class, 'would not be smaller')
            ->and(is_file($this->store->diffPath(1)))->toBeFalse();
    });

    it('refuses a diff with no colour change', function () {
        file_put_contents($this->dir . '/css/theme.1.css', SHEET . '.a{padding:1px}');
        $state = $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable());
        file_put_contents($this->dir . '/css/theme.1.css', SHEET . '.a{padding:2px}');

        expect(fn() => $this->store->buildDiff($state))->toThrow(InvalidSheet::class, 'no colour differences')
            ->and(is_file($this->store->diffPath(1)))->toBeFalse();
    });

    it('clears captured files', function () {
        file_put_contents($this->dir . '/css/theme.1.css', SHEET);
        $state = $this->store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable());
        $this->store->clear(1);

        expect($this->store->has($state))->toBeFalse()
            ->and($this->store->currentBaseHash(1))->toBe(hash('sha256', SHEET))
            ->and($this->store->currentBaseHash(2))->toBeNull();
    });
});

describe('HeadTags', function () {
    it('links both sheets with media queries for a light base', function () {
        $tags = HeadTags::build(state(), ['href' => '/css/theme.1.css', 'version' => 123], 'https://x/alt.css', 'js()', LOGO);

        expect($tags['style:theme'])->toMatchArray([
            'href' => '/css/theme.1.css', 'version' => 123, 'id' => 'darkmode-base',
            'media' => '(prefers-color-scheme: light)', 'data-scheme' => 'light',
        ])
            ->and($tags['style:darkmode-alt'])->toMatchArray([
                'href' => 'https://x/alt.css', 'id' => 'darkmode-alt',
                'media' => '(prefers-color-scheme: dark)', 'data-scheme' => 'dark', 'version' => 'aaaaaaaa',
            ])
            ->and($tags['script:darkmode-head'])->toBe('js()')
            // the inline script must come after both links
            ->and(array_keys($tags))->toBe(['style:theme', 'style:darkmode-alt', 'script:darkmode-head', 'style:darkmode-logo'])
            ->and($tags['style:darkmode-logo'])->toBe(LOGO);
    });

    it('swaps sides for a dark base (the plugin adds a light mode)', function () {
        $tags = HeadTags::build(state(Scheme::Dark), ['href' => '/t.css'], '/alt.css', '', LOGO);

        expect($tags['style:theme']['media'])->toBe('(prefers-color-scheme: dark)')
            ->and($tags['style:darkmode-alt']['data-scheme'])->toBe('light')
            ->and($tags)->not->toHaveKey('style:darkmode-logo');
    });

    it('keeps the base on in lightweight mode and marks the diff link', function () {
        $tags = HeadTags::build(state(), ['href' => '/t.css'], '/diff.css', '', LOGO, true);

        expect($tags['style:theme']['media'])->toBe('all')
            ->and($tags['style:darkmode-alt'])->toMatchArray([
                'href' => '/diff.css', 'media' => '(prefers-color-scheme: dark)', 'data-mode' => 'diff',
            ])
            ->and(HeadTags::build(state(), ['href' => '/t.css'], '/a.css', '', LOGO)['style:darkmode-alt'])
            ->not->toHaveKey('data-mode');
    });

    it('ships logo rules for explicit dark and for auto without JavaScript', function () {
        $css = (string) file_get_contents(__DIR__ . '/../../modules/darkmode/assets/logo.css');

        expect($css)->toContain('html[data-color-scheme="dark"] .uk-logo-inverse { display: block; }')
            ->and($css)->toContain('@media (prefers-color-scheme: dark)')
            ->and($css)->toContain('html:not([data-color-scheme]) .uk-logo-inverse { display: block; }');
    });

    it('strips comments and indentation from the inline script', function () {
        $src = file_get_contents(__DIR__ . '/../../modules/darkmode/assets/head.js');
        $js = HeadTags::script((string) $src);

        // Printed inline on every page (it must run before first paint): keep it small.
        expect($js)->toStartWith('(function () {')
            ->and($js)->not->toContain('Yoolab Dark Mode for YOOtheme Pro')
            ->and($js)->not->toContain('/*')
            ->and($js)->not->toContain("\n ")
            // Inline on every page: keep it small (about 4.2 KB with the first-paint hold and cross-tab sync, 1.6 KB gzip).
            ->and(strlen($js))->toBeLessThan(4608);
    });
});

describe('CssDiff', function () {
    it('keeps the source order, so a later rule still beats an earlier @media one', function () {
        $base = '.z{color:#fff}@media (min-width:1px){.a{color:#eee}}.a{color:#ddd}';
        $alt = '.z{color:#000}@media (min-width:1px){.a{color:#222}}.a{color:#333}';
        $css = CssDiff::build($base, $alt, Scheme::Dark);

        expect(strpos($css, '@media'))->toBeLessThan(strpos($css, '.a{color:#333}'))
            ->and(strpos($css, '.z{color:#000}'))->toBeLessThan(strpos($css, '@media'));
    });

    it('places a repeated declaration where it last occurs and merges only neighbours', function () {
        $base = '.a{color:#111}.b{color:#111}.a{color:#111}.c{color:#111}';
        $alt = '.a{color:#900}.b{color:#090}.a{color:#009}.c{color:#009}';
        $css = CssDiff::build($base, $alt, Scheme::Dark);
        $s = 'html:not([data-color-scheme="light"]) ';

        expect($css)->toContain($s . '.b{color:#090}' . "\n" . $s . '.a,' . $s . '.c{color:#009}')
            ->and($css)->not->toContain('#900');
    });

    it('keeps only changed colour declarations, scoped under the alternate scheme', function () {
        $base = ".a{color:#000;margin:0}\n.b{background:#fff}\nhtml{color:#111}\n:root{--uk-inverse:dark}";
        $alt = ".a{color:#fff;margin:4px}\n.b{background:#fff}\nhtml{color:#eee}\n:root{--uk-inverse:light}\n.c{border-color:red}";

        $css = CssDiff::build($base, $alt, Scheme::Dark);
        $scope = 'html:not([data-color-scheme="light"])';

        expect($css)->toContain("{$scope} .a{color:#fff}")
            ->and($css)->toContain("{$scope} .c{border-color:red}")
            ->and($css)->toContain("{$scope}{color:#eee}")
            ->and($css)->toContain("{$scope}{--uk-inverse:light}")
            ->and($css)->not->toContain('.b{')
            ->and($css)->not->toContain('margin');
    });

    it('splits selector lists and declarations only at top level', function () {
        $base = '.x:not(.a, .b), .y{color:#000;background:url("data:image/svg+xml;utf8,<svg a=\'1;2\'/>")}';
        $alt = '.x:not(.a, .b), .y{color:#fff;background:url("data:image/svg+xml;utf8,<svg a=\'3;4\'/>")}';

        $css = CssDiff::build($base, $alt, Scheme::Dark);

        expect($css)->toContain('html:not([data-color-scheme="light"]) .x:not(.a, .b),html:not([data-color-scheme="light"]) .y{')
            ->and($css)->toContain("url(\"data:image/svg+xml;utf8,<svg a='3;4'/>\")");
    });

    it('gives vendor-prefixed selectors their own rule', function () {
        $css = CssDiff::build(
            '.r::-moz-range-track, .r::-webkit-slider-runnable-track{background:#000}',
            '.r::-moz-range-track, .r::-webkit-slider-runnable-track{background:#fff}',
            Scheme::Dark,
        );

        expect(substr_count($css, '{background:#fff}'))->toBe(2);
    });

    it('keeps @media and nested @supports, and skips @keyframes and @font-face', function () {
        $base = "@media (min-width: 640px){@supports (display:grid){.g{color:#000}}}\n@keyframes k{from{color:#000}}\n@font-face{font-family:x;src:url(a.woff)}";
        $alt = "@media (min-width: 640px){@supports (display:grid){.g{color:#fff}}}\n@keyframes k{from{color:#fff}}\n@font-face{font-family:y;src:url(b.woff)}";

        $css = CssDiff::build($base, $alt, Scheme::Dark);

        expect($css)->toContain("@media (min-width: 640px){\n@supports (display:grid){\nhtml:not([data-color-scheme=\"light\"]) .g{color:#fff}\n}\n}")
            ->and($css)->not->toContain('keyframes')
            ->and($css)->not->toContain('font-face');
    });

    it('scopes a light mode for a dark base, and returns nothing without a change', function () {
        expect(CssDiff::build('.a{color:#fff}', '.a{color:#000}', Scheme::Light))
            ->toContain('html:not([data-color-scheme="dark"]) .a{color:#000}')
            ->and(CssDiff::build('.a{color:#fff}', '.a{color:#fff}', Scheme::Dark))->toBe('');
    });
});

describe('CssUrls', function () {
    it('rewrites only relative references, idempotently', function () {
        $css = '.a{background:url(img/a.png)}.b{background:url( \'../b.png\' )}'
            . '.c{background:url(data:image/svg+xml;utf8,<svg/>)}.d{background:url("https://cdn.test/d.png")}'
            . '.e{background:url(/root/e.png)}.f{background:url(//cdn.test/f.png)}.g{fill:url(#grad)}';

        $out = CssUrls::absolutize($css, '/theme/css/');

        expect($out)->toContain('.a{background:url(/theme/css/img/a.png)}')
            ->and($out)->toContain(".b{background:url('/theme/css/../b.png')}")
            ->and($out)->toContain('url(data:image/svg+xml;utf8,<svg/>)')
            ->and($out)->toContain('url("https://cdn.test/d.png")')
            ->and($out)->toContain('url(/root/e.png)')
            ->and($out)->toContain('url(//cdn.test/f.png)')
            ->and($out)->toContain('url(#grad)')
            ->and(CssUrls::absolutize($out, '/theme/css'))->toBe($out);
    });
});

describe('ColorRemap', function () {
    it('gives the same output as the spike reference, in both directions', function (string $name) {
        $dir = dirname(__DIR__) . '/fixtures';
        $out = ColorRemap::remap((string) file_get_contents("{$dir}/remap-{$name}.css"));

        expect($out['css'])->toBe(file_get_contents("{$dir}/remap-{$name}.expected.css"))
            ->and($out['stats'])->toBe(['colors' => 25, 'changed' => 23, 'kept' => 2]);
    })->with(['light', 'dark']);

    it('keeps each colour\'s contrast against the page, on the opposite surface', function () {
        $light = ColorRemap::remap("html{background:#fff;color:#666}.a{color:#1e87f0}")['css'];
        preg_match_all('/#[0-9a-f]{6}/', $light, $m);
        [$bg, $text, $accent] = array_map(fn(string $hex) => ColorRemap::parse($hex), $m[0]);
        $ratio = fn(array $x, array $y) => (max(ColorRemap::luminance($x), ColorRemap::luminance($y)) + 0.05) / (min(ColorRemap::luminance($x), ColorRemap::luminance($y)) + 0.05);
        $white = [255.0, 255.0, 255.0, 1.0];

        expect(ColorRemap::luminance($bg))->toBeLessThan(0.02)
            ->and($ratio($text, $bg))->toEqualWithDelta($ratio(ColorRemap::parse('#666'), $white), 0.05)
            ->and($ratio($accent, $bg))->toEqualWithDelta($ratio(ColorRemap::parse('#1e87f0'), $white), 0.05)
            ->and(ColorRemap::isLight("html{background:#fff}"))->toBeTrue()
            ->and(ColorRemap::isLight("html{background:#121212}"))->toBeFalse();
    });

    it('remaps a dark translucent overlay with its text, so the text stays readable', function () {
        $out = ColorRemap::remap('html{background:#fff}.o{background:rgba(48,48,51,.93)}.o .t{color:#fff}.d{border-top:1px solid rgba(0,0,0,.1)}')['css'];
        preg_match('/\.o\{background:(rgba\([^)]*\))\}/', $out, $bg);
        preg_match('/\.o \.t\{color:(#[0-9a-f]{6})\}/', $out, $text);
        $ratio = fn(array $x, array $y) => (max(ColorRemap::luminance($x), ColorRemap::luminance($y)) + 0.05) / (min(ColorRemap::luminance($x), ColorRemap::luminance($y)) + 0.05);
        $overlay = ColorRemap::parse($bg[1]);
        $page = [18.0, 18.0, 18.0, 1.0];
        $composited = array_map(fn(int $i) => $overlay[$i] * $overlay[3] + $page[$i] * (1 - $overlay[3]), [0, 1, 2]) + [3 => 1.0];

        expect($ratio(ColorRemap::parse($text[1]), $composited))->toBeGreaterThan(4.5)
            ->and($out)->not->toContain('rgba(0, 0, 0, 0.1)');
    });

    it('leaves selectors, urls, custom properties, fonts and shadows alone, and remaps inline SVG icons', function () {
        $out = ColorRemap::remap((string) file_get_contents(dirname(__DIR__) . '/fixtures/remap-light.css'))['css'];

        expect($out)->toContain('a:hover, .white {')
            ->and($out)->toContain('url(../images/hero-#fff.jpg)')
            ->and($out)->toContain('--accent: #1e87f0')
            ->and($out)->toContain('content: "#000"; font-family: "White Rabbit", black;')
            ->and($out)->toContain('box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08)')
            ->and($out)->toContain('text-shadow: 0 1px 2px rgba(0, 0, 0, 0.2)')
            ->and($out)->not->toContain('%23666')
            ->and($out)->not->toContain('%23303033');
    });
});

describe('ContrastReport', function () {
    it('gives the same regressions as the spike reference', function () {
        $dir = dirname(__DIR__) . '/fixtures';
        [$main, $alt] = [(string) file_get_contents("{$dir}/contrast-main.css"), (string) file_get_contents("{$dir}/contrast-alt.css")];
        $expected = json_decode((string) file_get_contents("{$dir}/contrast.expected.json"), true);

        expect(ContrastReport::report($main)['pairs'])->toHaveCount($expected['pairs']['main'])
            ->and(ContrastReport::report($alt)['pairs'])->toHaveCount($expected['pairs']['alt'])
            ->and(json_decode((string) json_encode(ContrastReport::regressions($main, $alt)), true))->toEqual($expected['regressions']);
    });

    it('skips states, print media, icons and colours it cannot know', function () {
        $selectors = array_column(ContrastReport::report((string) file_get_contents(dirname(__DIR__) . '/fixtures/contrast-main.css'))['pairs'], 'selector');

        expect($selectors)->not->toContain('a:hover')
            ->and($selectors)->not->toContain('.uk-icon-link')
            ->and($selectors)->not->toContain('.uk-hero')
            ->and(implode("\n", $selectors))->not->toContain('--accent')
            ->and($selectors)->toContain('.uk-section-primary:not(.uk-preserve-color) a')
            ->and($selectors)->toContain(':where(.uk-tile-primary:not(.uk-preserve-color)) > *');
    });

    it('groups the regressions by colour pair, lowest ratio first', function () {
        $dir = dirname(__DIR__) . '/fixtures';
        $check = ContrastReport::check((string) file_get_contents("{$dir}/contrast-main.css"), (string) file_get_contents("{$dir}/contrast-alt.css"));
        $pairs = array_map(fn(array $g) => $g['fg'] . '/' . $g['bg'], $check['groups']);

        expect($pairs)->toBe(array_values(array_unique($pairs)))
            ->and($check['total'])->toBe(count($pairs))
            ->and(array_sum(array_column($check['groups'], 'count')))->toBe(11)
            ->and($check['groups'][0])->toMatchArray(['fg' => '#eeeeee', 'bg' => '#dddddd', 'kind' => 'new']);
    });

    it('reports nothing when the alternate sheet keeps every contrast', function () {
        $css = (string) file_get_contents(dirname(__DIR__) . '/fixtures/contrast-main.css');

        expect(ContrastReport::check($css, $css)['total'])->toBe(0);
    });
});
