<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/yootheme-html.php';

use DarkMode\DarkImages;
use DarkMode\Tests\FakeElement;
use YOOtheme\Event;
use YOOtheme\Html\HtmlElement;

/** Stand-in for YOOtheme's image listeners: JPEG => <picture> with a WebP source, SVG => bare <img>. */
function fakePipeline(HtmlElement $el): HtmlElement
{
    $src = (string) $el->attr('src');
    $url = '/cache/' . basename($src);
    if (str_ends_with($src, '.svg')) {
        return new FakeElement('img', ['src' => $src, 'alt' => 'x', 'loading' => 'lazy']);
    }

    return new FakeElement('picture', [], [
        new FakeElement('source', ['type' => 'image/webp', 'srcset' => "{$url}.webp 768w"]),
        new FakeElement('img', ['src' => $url, 'alt' => 'x', 'loading' => 'lazy']),
    ]);
}

/** Renders the image as the template of $node would: inside the View loader frame. */
function renderIn(array $props, string $src): string
{
    return DarkImages::within((object) ['props' => $props], fn() => DarkImages::handle(
        new FakeElement('Image', ['src' => $src]),
        [],
        fn(HtmlElement $e) => fakePipeline($e),
    )->render());
}

beforeEach(function () {
    Event::$pipeline = fn(HtmlElement $el) => fakePipeline($el);
});

describe('DarkImages', function () {
    it('needs YOOtheme Pro 5.0.59 or later (CVE-2026-102785, CVE-2026-149343)', function () {
        expect(DarkImages::supported('5.0.59'))->toBeTrue()
            ->and(DarkImages::supported('5.0.60'))->toBeTrue()
            ->and(DarkImages::supported('5.0.58'))->toBeFalse()
            ->and(DarkImages::supported('5.0.52'))->toBeFalse()
            ->and(DarkImages::supported('4.5.33'))->toBeFalse()
            ->and(DarkImages::supported(null))->toBeFalse()
            ->and(DarkImages::supported(''))->toBeFalse();
    });

    it('adds the field after every image entry of the fieldset', function () {
        $type = [
            'name' => 'image',
            'fields' => ['image' => ['label' => 'Image', 'type' => 'image'], 'image_alt' => ['label' => 'Alt']],
            'fieldset' => ['default' => ['type' => 'tabs', 'fields' => [
                ['title' => 'Content', 'fields' => ['image', 'image_alt', 'link']],
                ['title' => 'Settings', 'fields' => [['label' => 'Image', 'type' => 'group', 'fields' => ['image_width']]]],
            ]]],
        ];

        $out = DarkImages::addField($type);

        expect($out['fieldset']['default']['fields'][0]['fields'])->toBe(['image', 'darkmode_image', 'image_alt', 'link'])
            ->and($out['fieldset']['default']['fields'][1])->toBe($type['fieldset']['default']['fields'][1])
            ->and($out['fields']['darkmode_image']['type'])->toBe('image')
            ->and($out['fields']['darkmode_image']['enable'])->toBe('image')
            ->and(DarkImages::addField($out))->toBe($out); // idempotent
    });

    it('leaves types without an image field alone', function () {
        $text = ['name' => 'text', 'fields' => ['content' => ['type' => 'editor']], 'fieldset' => ['default' => ['fields' => ['content']]]];
        $icon = ['name' => 'x', 'fields' => ['image' => ['type' => 'text']], 'fieldset' => ['default' => ['fields' => ['image']]]];
        $hidden = ['name' => 'y', 'fields' => ['image' => ['type' => 'image']], 'fieldset' => ['default' => ['fields' => ['other']]]];

        expect(DarkImages::addField($text))->toBe($text)
            ->and(DarkImages::addField($icon))->toBe($icon)
            ->and(DarkImages::addField($hidden))->toBe($hidden);
    });

    it('reads the frame from array or object props', function () {
        expect(DarkImages::frame((object) ['props' => ['image' => 'a.jpg', 'darkmode_image' => 'a-dark.jpg']]))->toBe(['a.jpg', 'a-dark.jpg'])
            ->and(DarkImages::frame((object) ['props' => (object) ['image' => 'b.jpg', 'darkmode_image' => 'b-dark.jpg']]))->toBe(['b.jpg', 'b-dark.jpg'])
            ->and(DarkImages::frame((object) ['props' => ['image' => 'c.jpg', 'darkmode_image' => '']]))->toBeNull()
            ->and(DarkImages::frame((object) ['props' => ['image' => 'c.jpg', 'darkmode_image' => 'c.jpg']]))->toBeNull()
            ->and(DarkImages::frame((object) ['type' => 'section']))->toBeNull();
    });

    it('scopes the dark image to the element being rendered', function () {
        $a = (object) ['props' => ['image' => 'images/a.jpg', 'darkmode_image' => 'images/a-dark.jpg']];
        $child = (object) ['props' => ['image' => 'images/a.jpg']];
        $seen = [];

        DarkImages::within($a, function () use ($child, &$seen) {
            $seen[] = DarkImages::darkFor('images/a.jpg');
            $seen[] = DarkImages::darkFor('images/other.jpg');
            DarkImages::within($child, function () use (&$seen) {
                $seen[] = DarkImages::darkFor('images/a.jpg'); // a child without its own dark image
            });
            $seen[] = DarkImages::darkFor('images/a.jpg'); // back in the parent
        });
        $seen[] = DarkImages::darkFor('images/a.jpg'); // outside any element

        expect($seen)->toBe(['images/a-dark.jpg', null, null, 'images/a-dark.jpg', null]);
    });

    it('lets two elements share a light image with different dark ones', function () {
        $jpg = renderIn(['image' => 'images/a.jpg', 'darkmode_image' => 'images/a-dark.jpg'], 'images/a.jpg');
        $svg = renderIn(['image' => 'images/a.jpg', 'darkmode_image' => 'images/a-dark.svg'], 'images/a.jpg');

        expect($jpg)->toContain('data-darkmode-src="/cache/a-dark.jpg"')
            ->and($svg)->toContain('data-darkmode-src="images/a-dark.svg"')
            ->and($svg)->not->toContain('a-dark.jpg');
    });

    it('keeps the frame stack balanced when a template throws', function () {
        $a = (object) ['props' => ['image' => 'x.jpg', 'darkmode_image' => 'y.jpg']];
        try {
            DarkImages::within($a, fn() => throw new RuntimeException('boom'));
        } catch (RuntimeException) {
        }

        expect(DarkImages::darkFor('x.jpg'))->toBeNull();
    });

    it('passes images without a dark counterpart through untouched', function () {
        $next = fn(HtmlElement $el) => fakePipeline($el);
        $out = DarkImages::handle(new FakeElement('Image', ['src' => 'images/a.jpg']), [], $next);

        expect($out->render())->not->toContain('data-darkmode');
    });

    it('annotates a <picture> with the dark source set and fallback', function () {
        $html = renderIn(['image' => 'images/a.jpg', 'darkmode_image' => 'images/a-dark.jpg'], 'images/a.jpg');

        expect($html)->toBe(
            '<picture><source type="image/webp" srcset="/cache/a.jpg.webp 768w" data-darkmode-srcset="/cache/a-dark.jpg.webp 768w">'
            . '<img src="/cache/a.jpg" alt="x" loading="lazy" data-darkmode-src="/cache/a-dark.jpg"></picture>',
        );
    });

    it('blanks light sources when the dark image is a bare <img> (SVG)', function () {
        $html = renderIn(['image' => 'images/a.jpg', 'darkmode_image' => 'images/a-dark.svg'], 'images/a.jpg');

        expect($html)->toContain('srcset="/cache/a.jpg.webp 768w" data-darkmode-srcset=""')
            ->and($html)->toContain('data-darkmode-src="images/a-dark.svg"');
    });

    it('takes the dark <img> fallback when the light image is a bare <img>', function () {
        $html = renderIn(['image' => 'images/a.svg', 'darkmode_image' => 'images/a-dark.jpg'], 'images/a.svg');

        expect($html)->toBe('<img src="images/a.svg" alt="x" loading="lazy" data-darkmode-src="/cache/a-dark.jpg">');
    });

    it('does not recurse into its own listener for the dark image', function () {
        $calls = 0;
        Event::$pipeline = function (HtmlElement $el) use (&$calls) {
            $calls++;

            return DarkImages::handle($el, [], fn(HtmlElement $e) => fakePipeline($e));
        };

        // The re-entrant emit for the dark image runs this listener again; it must pass straight through.
        $html = renderIn(['image' => 'images/a.svg', 'darkmode_image' => 'images/b.svg'], 'images/a.svg');

        expect($calls)->toBe(1)->and($html)->toContain('data-darkmode-src="images/b.svg"');
    });
});
