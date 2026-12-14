<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/header-doubles.php';

use DarkMode\HeaderToggle;
use DarkMode\Joomla\HeaderModules;
use DarkMode\Scheme;
use DarkMode\SheetStore;
use DarkMode\Tests\FakeModuleEvent;
use DarkMode\Tests\FakePlatform;
use DarkMode\Wordpress\HeaderItem;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Document\HtmlDocument;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\Theme\Widgets\WidgetsListener;

/** A platform with a captured scheme for theme 1 (active), or none. */
function headerPlatform(string $dir, bool $captured): FakePlatform
{
    $store = new SheetStore($dir . '/css', $dir . '/store', 'https://example.test/store/', '/css');
    if (!$captured) {
        return new FakePlatform($store, null);
    }
    file_put_contents($dir . '/css/theme.1.css', "/* YOOtheme Pro v5.0.58 compiled on 2026-12-10T00:00:00+00:00 */\nhtml{background:#fff}");

    return new FakePlatform($store, $store->capture(1, Scheme::Light, 'fuse', new DateTimeImmutable('2026-12-10T12:00:00Z')));
}

/** @param array<string, mixed> $extra */
function headerConfig(array $extra = []): Config
{
    return new Config($extra + [
        'theme.id' => 1,
        'theme.active' => true,
        '~theme.' . HeaderToggle::DESKTOP => 'navbar:end',
        '~theme.' . HeaderToggle::MOBILE => 'navbar-mobile:start',
    ]);
}

beforeEach(function () {
    $this->dir = tempDir();
    $GLOBALS['yootheme_app'] = [WidgetsListener::class => new WidgetsListener(), Metadata::class => new Metadata()];
});
afterEach(function () {
    removeDir($this->dir);
    unset($GLOBALS['yootheme_app']);
});

describe('HeaderItem (WordPress)', function () {
    it('appends the toggle to the configured sidebar at the configured edge and loads the assets', function () {
        $item = new HeaderItem(headerConfig(), headerPlatform($this->dir, true));
        $listener = $GLOBALS['yootheme_app'][WidgetsListener::class];
        $listener->widgets = ['navbar' => [(object) ['id' => 'menu']], 'navbar-mobile' => [(object) ['id' => 'logo']]];

        $item->append('navbar');
        $item->append('navbar-mobile');
        $item->append('toolbar-left');

        expect(array_column($listener->widgets['navbar'], 'id'))->toBe(['menu', 'darkmode-toggle'])
            ->and(array_column($listener->widgets['navbar-mobile'], 'id'))->toBe(['darkmode-toggle', 'logo'])
            ->and($listener->widgets)->not->toHaveKey('toolbar-left')
            ->and($listener->widgets['navbar'][1]->content)->toContain(' hidden>')
            ->and($GLOBALS['yootheme_app'][Metadata::class]->set)->toHaveKeys(['style:darkmode-toggle', 'script:darkmode-toggle']);
    });

    it('marks only a configured sidebar as active, and only with a scheme or in the customizer', function () {
        $live = new HeaderItem(headerConfig(), headerPlatform($this->dir, true));
        $none = new HeaderItem(headerConfig(), headerPlatform($this->dir, false));
        $preview = new HeaderItem(headerConfig(['app.isCustomizer' => true]), headerPlatform($this->dir, false));

        expect($live->isActive(false, 'navbar'))->toBeTrue()
            ->and($live->isActive(false, 'header'))->toBeFalse()
            ->and($live->isActive(true, 'header'))->toBeTrue()
            ->and($none->isActive(false, 'navbar'))->toBeFalse()
            ->and($preview->isActive(false, 'navbar'))->toBeTrue();
    });

    it('adds nothing without a captured scheme outside the customizer', function () {
        (new HeaderItem(headerConfig(), headerPlatform($this->dir, false)))->append('navbar');

        expect($GLOBALS['yootheme_app'][WidgetsListener::class]->widgets)->toBe([])
            ->and($GLOBALS['yootheme_app'][Metadata::class]->set)->toBe([]);
    });
    it('puts "start" right after the menu widgets at the head of the position', function () {
        $item = new HeaderItem(headerConfig(['~theme.' . HeaderToggle::DESKTOP => 'navbar:start']), headerPlatform($this->dir, true));
        $listener = $GLOBALS['yootheme_app'][WidgetsListener::class];
        $listener->widgets = ['navbar' => [
            (object) ['id' => 'm1', 'type' => 'menu'],
            (object) ['id' => 'm2', 'type' => 'menu'],
            (object) ['id' => 'text', 'type' => 'text'],
            (object) ['id' => 'm3', 'type' => 'menu'],
        ]];

        $item->append('navbar');

        expect(array_column($listener->widgets['navbar'], 'id'))->toBe(['m1', 'm2', 'darkmode-toggle', 'text', 'm3']);
    });

    it('does nothing in the admin or in cron, like YOOtheme\'s own widget listeners', function (string $flag) {
        $GLOBALS[$flag] = true;
        $item = new HeaderItem(headerConfig(), headerPlatform($this->dir, true));
        $item->append('navbar');

        expect($GLOBALS['yootheme_app'][WidgetsListener::class]->widgets)->toBe([])
            ->and($item->isActive(false, 'navbar'))->toBeFalse()
            ->and($item->isActive(true, 'navbar'))->toBeTrue();
        unset($GLOBALS[$flag]);
    })->with(['wp_admin', 'wp_cron']);
});

describe('HeaderModules (Joomla)', function () {
    it('adds one mod_custom per configured position, at its edge', function () {
        $event = new FakeModuleEvent([(object) ['id' => 7, 'position' => 'navbar']]);
        (new HeaderModules(headerConfig(['~theme.' . HeaderToggle::NO_AUTO => true]), headerPlatform($this->dir, true), new HtmlDocument()))->handle($event);

        $ours = array_values(array_filter($event->modules, fn($m) => str_starts_with((string) $m->id, 'darkmode-toggle')));
        expect(array_map(fn($m) => $m->position, $event->modules))->toBe(['navbar-mobile', 'navbar', 'navbar'])
            ->and($ours)->toHaveCount(2)
            ->and($ours[0]->module)->toBe('mod_custom')
            ->and($ours[0]->name)->not->toBe('')
            ->and(json_decode($ours[0]->params, true))->toBe(['layout' => 'blank'])
            ->and($ours[0]->content)->toContain('data-darkmode-scheme-only')
            ->and($GLOBALS['yootheme_app'][Metadata::class]->set)->toHaveKey('script:darkmode-toggle');
    });

    it('places "start" after the position\'s leading menu modules and "end" after its last module', function (string $edge, array $expected) {
        $event = new FakeModuleEvent([
            (object) ['id' => 'A', 'position' => 'navbar', 'module' => 'mod_menu'],
            (object) ['id' => 'B', 'position' => 'toolbar-left', 'module' => 'mod_custom'],
            (object) ['id' => 'C', 'position' => 'navbar', 'module' => 'mod_custom'],
            (object) ['id' => 'D', 'position' => 'navbar', 'module' => 'mod_menu'],
            (object) ['id' => 'E', 'position' => 'footer', 'module' => 'mod_custom'],
        ]);
        $config = headerConfig(['~theme.' . HeaderToggle::DESKTOP => "navbar:{$edge}", '~theme.' . HeaderToggle::MOBILE => '']);
        (new HeaderModules($config, headerPlatform($this->dir, true), new HtmlDocument()))->handle($event);

        expect(array_map(fn($m) => str_starts_with((string) $m->id, 'darkmode-toggle') ? 'T' : $m->id, $event->modules))->toBe($expected);
    })->with([
        'start' => ['start', ['A', 'T', 'B', 'C', 'D', 'E']],
        'end' => ['end', ['A', 'B', 'C', 'D', 'T', 'E']],
    ]);

    it('leaves the list alone in the admin, on non-HTML documents, or without a scheme', function (array $config, bool $captured, ?string $doc) {
        $event = new FakeModuleEvent([(object) ['id' => 7, 'position' => 'navbar']]);
        $document = $doc === null ? null : new $doc();
        (new HeaderModules(headerConfig($config), headerPlatform($this->dir, $captured), $document))->handle($event);

        expect($event->modules)->toHaveCount(1);
    })->with([
        'admin' => [['app.isAdmin' => true], true, HtmlDocument::class],
        'json document' => [[], true, Document::class],
        'no document' => [[], true, null],
        'no scheme' => [[], false, HtmlDocument::class],
        'hidden' => [['~theme.' . HeaderToggle::DESKTOP => '', '~theme.' . HeaderToggle::MOBILE => ''], true, HtmlDocument::class],
    ]);
});

describe('HeaderToggle::insert', function () {
    it('starts or ends an empty position at the ends of the whole list', function () {
        $list = [(object) ['p' => 'x']];
        $in = fn(object $o): bool => ($o->p ?? null) === 'y';
        $menu = fn(object $o): bool => false;

        expect(HeaderToggle::insert($list, (object) ['t' => 1], 'start', $in, $menu)[0])->toHaveProperty('t')
            ->and(HeaderToggle::insert($list, (object) ['t' => 1], 'end', $in, $menu)[1])->toHaveProperty('t');
    });
});
