<?php

declare(strict_types=1);

use DarkMode\HeadTags;
use DarkMode\InvalidSheet;
use DarkMode\Scheme;
use DarkMode\SheetStore;
use DarkMode\SheetValidator;
use DarkMode\State;

const LOGO = ['href' => '/assets/logo.css', 'version' => 'abc'];
const SHEET = "/* YOOtheme Pro v5.0.58 compiled on 2026-12-10T00:00:00+00:00 */\nhtml{background:#fff}";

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

    it('reports the pending switch-back, then staleness', function () {
        $s = state(alt: str_repeat('a', 64), baseHash: str_repeat('a', 64));
        expect($s->isSameAsBase(str_repeat('a', 64)))->toBeTrue()
            ->and($s->isStale(str_repeat('a', 64)))->toBeFalse()
            // owner switched back and saved: a new base hash, recorded nowhere yet -> stale is
            // reported only against the hash at capture, which equals the alt hash at capture time
            ->and($s->isStale(str_repeat('b', 64)))->toBeTrue();

        $recorded = state(alt: str_repeat('a', 64), baseHash: str_repeat('b', 64));
        expect($recorded->isStale(str_repeat('b', 64)))->toBeFalse()
            ->and($recorded->isStale(str_repeat('c', 64)))->toBeTrue();
    });
});

describe('SheetStore', function () {
    beforeEach(function () {
        $this->dir = tempDir();
        $this->store = new SheetStore($this->dir . '/css', $this->dir . '/uploads/darkmode', 'https://example.test/uploads/darkmode/');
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

    it('ships logo rules for explicit dark and for auto without JavaScript', function () {
        $css = (string) file_get_contents(__DIR__ . '/../../modules/darkmode/assets/logo.css');

        expect($css)->toContain('html[data-color-scheme="dark"] .uk-logo-inverse { display: block; }')
            ->and($css)->toContain('@media (prefers-color-scheme: dark)')
            ->and($css)->toContain('html:not([data-color-scheme]) .uk-logo-inverse { display: block; }');
    });

    it('strips only the leading doc comment from the script', function () {
        $src = file_get_contents(__DIR__ . '/../../modules/darkmode/assets/head.js');
        $js = HeadTags::script((string) $src);

        expect($js)->toStartWith('(function () {')
            ->and($js)->not->toContain('Dark Mode for YOOtheme Pro')
            ->and(strlen($js))->toBeLessThan(2048);
    });
});
