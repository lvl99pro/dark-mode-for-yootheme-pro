<?php

/*
 * Minimal test doubles for the two YOOtheme classes DarkImages touches. Unit tests run without
 * YOOtheme; these mirror only the behaviour DarkImages relies on (see stubs/yootheme.stub).
 */

declare(strict_types=1);

namespace YOOtheme\Html {
    if (!interface_exists(HtmlElement::class)) {
        interface HtmlElement
        {
            public function attr(string $name, string ...$names);

            public function withAttr(string $name, mixed $value = null);

            public function children(): array;

            public function withChildren(mixed $children);

            public function open(): string;

            public function render(): string;
        }
    }
}

namespace DarkMode\Tests {
    use YOOtheme\Html\HtmlElement;

    final class FakeElement implements HtmlElement
    {
        /** @param array<string, string> $attrs @param list<HtmlElement> $children */
        public function __construct(public string $tag, public array $attrs = [], public array $children = []) {}

        public function attr(string $name, string ...$names)
        {
            return $this->attrs[$name] ?? null;
        }

        public function withAttr(string $name, mixed $value = null)
        {
            $copy = clone $this;
            $copy->attrs[$name] = (string) $value;

            return $copy;
        }

        public function children(): array
        {
            return $this->children;
        }

        public function withChildren(mixed $children)
        {
            $copy = clone $this;
            $copy->children = $children;

            return $copy;
        }

        public function open(): string
        {
            $attrs = '';
            foreach ($this->attrs as $k => $v) {
                $attrs .= ' ' . $k . '="' . htmlspecialchars($v, ENT_QUOTES) . '"';
            }

            return "<{$this->tag}{$attrs}>" . implode('', array_map(fn($c) => $c->render(), $this->children));
        }

        public function render(): string
        {
            return $this->open() . ($this->tag === 'img' || $this->tag === 'source' ? '' : "</{$this->tag}>");
        }
    }
}

namespace YOOtheme {
    if (!class_exists(Event::class)) {
        /** Runs the registered pipeline (the "rest of YOOtheme's image listeners") on the element. */
        abstract class Event
        {
            /** @var (callable(\YOOtheme\Html\HtmlElement): \YOOtheme\Html\HtmlElement)|null */
            public static $pipeline = null;

            public static function emit(string $event, mixed ...$arguments): mixed
            {
                [$kernel, $element] = $arguments;

                return (self::$pipeline ?? $kernel)($element);
            }
        }
    }
}
