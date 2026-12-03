<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Support\HtmlToMarkdown;
use App\Support\Markdown;
use App\Support\MarkdownRoundTrip;
use Closure;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\HtmlString;

/**
 * Every long-text field in the panel, in two modes over one document.
 *
 * The author asked to be able to write in markdown and to write visually, with the same
 * buttons they had before, and to see what they are making. So each long text is one
 * component group:
 *
 *   mode      Markdown or Visueel, remembered per admin (a session key, never per field)
 *   source    the markdown itself, in a monospace textarea - the thing we store
 *   preview   the source rendered by App\Support\Markdown, the renderer the learner page
 *             uses, so the author sees the trainee's page and not an approximation of it
 *   visual    Filament's RichEditor (Tiptap), loaded from the source and saved back to it
 *   refusal   the sentence shown instead of the editor when the markdown holds something
 *             the visual mode cannot write back - see App\Support\MarkdownRoundTrip
 *
 * Markdown stays the stored format. `expand()` turns stored markdown into form state
 * (adding the html the visual editor starts from) and `collapse()` turns submitted form
 * state back into markdown, so no caller has to know which mode the author was in.
 */
final class LongTextEditor
{
    /**
     * The session key that remembers the mode. Per admin, because the session is; not per
     * field, because an author who prefers markdown prefers it for every field.
     */
    public const MODE_SESSION_KEY = 'panel.text-mode';

    /**
     * What a long text may hold. The column is a text column, but a 200 000 character
     * lesson is not a lesson and a limit is cheaper than finding out on the page.
     */
    public const MAX_LENGTH = 20000;

    /**
     * The stored keys this class owns. Everything else on the form is left alone.
     */
    private const FIELDS = ['summary', 'body', 'objectives', 'done_when', 'explanation'];

    private function __construct() {}

    /**
     * The components for one long text, to be splatted into a schema.
     *
     * @return array<int, mixed>
     */
    public static function fields(
        string $name,
        string $label,
        bool $required = false,
        int $rows = 8,
        bool $history = false,
    ): array {
        return [
            ToggleButtons::make($name.'_mode')
                ->label(__('catalog.text_mode'))
                ->options([
                    'markdown' => __('catalog.text_mode_markdown'),
                    'visueel' => __('catalog.text_mode_visual'),
                ])
                ->default(static fn (): string => self::rememberedMode())
                ->inline()
                ->live()
                ->afterStateUpdated(static function (?string $state, Get $get, Set $set) use ($name): void {
                    // Remember the choice where the next field will look for it.
                    if ($state !== null && $state !== '') {
                        session()->put(self::MODE_SESSION_KEY, $state);
                    }

                    // The switch carries the text with it, in both directions: the mode
                    // that is opened is filled from the one that is left behind. Without
                    // this an author who writes in markdown and glances at the visual
                    // editor saw the text as it was when the page loaded.
                    self::carry($get, $set, $name, $state === 'visueel');
                }),
            Textarea::make($name)
                ->label($label)
                ->rows($rows)
                ->required($required)
                ->maxLength(self::MAX_LENGTH)
                ->live(debounce: 600)
                ->helperText(__('catalog.markdown_help'))
                ->rules([static fn (): array => [self::markdownRule()]])
                ->visible(static fn (Get $get): bool => self::showsMarkdown($get, $name)),
            Placeholder::make($name.'_preview')
                ->label(__('catalog.markdown_preview'))
                ->content(static fn (Get $get): HtmlString => new HtmlString(
                    '<div class="vp-md-preview">'.Markdown::html(self::source($get, $name))->toHtml().'</div>',
                ))
                ->visible(static fn (Get $get): bool => self::showsMarkdown($get, $name)),
            RichEditor::make($name.'_visual')
                ->label($label)
                ->required($required)
                ->toolbarButtons(self::toolbar($history))
                ->rules([static fn (): array => [self::visualRule()]])
                ->visible(static fn (Get $get): bool => self::visual($get, $name)),
            Placeholder::make($name.'_refusal')
                ->content(static fn (): string => MarkdownRoundTrip::sentence())
                ->visible(static fn (Get $get): bool => self::refused($get, $name)),
        ];
    }

    /**
     * Form state for one record: markdown in, markdown plus the visual editor's html out.
     *
     * `$names` lists the long texts the form always shows. A text that has no translation
     * yet is absent from the stored values, and its mode has to exist anyway - otherwise
     * the switch on an empty field has no state and the mode is silently markdown.
     *
     * @param  array<string, mixed>  $values
     * @param  list<string>  $names
     * @return array<string, mixed>
     */
    public static function expand(array $values, array $names = []): array
    {
        foreach ($names as $name) {
            if (! array_key_exists($name, $values)) {
                $values[$name] = '';
            }
        }

        foreach ($values as $key => $value) {
            if (! is_string($key) || ! self::isLongText($key) || ! is_string($value)) {
                continue;
            }

            // The mode travels with the state: a component default is not enough, because
            // a form that was filled explicitly keeps exactly the keys it was given.
            $values[$key.'_mode'] = self::rememberedMode();

            // An empty text has no html to start from: handing the editor an empty string
            // asks it to parse nothing, and its document parser has no body to point at.
            if (trim($value) !== '') {
                $values[$key.'_visual'] = Markdown::html($value)->toHtml();
            }
        }

        return $values;
    }

    /**
     * Form state back to what we store: whichever mode the author used, the answer is
     * markdown, and the visual-only keys never leave the form.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function collapse(array $values): array
    {
        // Which long texts the submitted form holds is not obvious: a hidden component is
        // not dehydrated, so in Visueel mode the markdown field is missing from the data
        // and only `body_nl_visual` is there. The keys that are present say which texts
        // were edited, and each one is collapsed from its own base name.
        $texts = [];

        foreach (array_keys($values) as $key) {
            if (! is_string($key)) {
                continue;
            }

            $base = preg_replace('/_(visual|mode)$/', '', $key) ?? $key;

            if (self::isLongText($base)) {
                $texts[$base] = true;
            }
        }

        foreach (array_keys($texts) as $base) {
            $source = is_string($values[$base] ?? null) ? $values[$base] : '';
            $mode = is_string($values[$base.'_mode'] ?? null) ? $values[$base.'_mode'] : 'markdown';

            // A refused body stays markdown: the visual editor was never opened for it, so
            // anything it might hold is a stale copy and must not win.
            if ($mode === 'visueel' && ! MarkdownRoundTrip::refuses($source)) {
                $values[$base] = HtmlToMarkdown::convert(self::visualHtml($values[$base.'_visual'] ?? null));
            }

            unset($values[$base.'_visual'], $values[$base.'_mode']);
        }

        return $values;
    }

    /**
     * The same two, for a repeater: a row is a form of its own.
     *
     * @param  array<array-key, mixed>  $rows
     * @param  list<string>  $names
     * @return array<array-key, mixed>
     */
    public static function expandRows(array $rows, array $names = []): array
    {
        return array_map(
            static fn (mixed $row): mixed => is_array($row) ? self::expand($row, $names) : $row,
            $rows,
        );
    }

    /**
     * @param  array<array-key, mixed>  $rows
     * @return array<array-key, mixed>
     */
    public static function collapseRows(array $rows): array
    {
        return array_map(
            static fn (mixed $row): mixed => is_array($row) ? self::collapse($row) : $row,
            $rows,
        );
    }

    public static function rememberedMode(): string
    {
        $mode = session()->get(self::MODE_SESSION_KEY);

        return is_string($mode) && in_array($mode, ['markdown', 'visueel'], true) ? $mode : 'markdown';
    }

    /**
     * The toolbar: exactly the constructs the panel can store, and undo/redo only where
     * the author asked for it (the lesson body, where the most text is written).
     *
     * @return list<string>
     */
    private static function toolbar(bool $history): array
    {
        $tools = [
            'bold', 'italic', 'link',
            'h2', 'h3',
            'bulletList', 'orderedList',
            'blockquote', 'code', 'codeBlock',
        ];

        if ($history) {
            $tools[] = 'undo';
            $tools[] = 'redo';
        }

        return $tools;
    }

    /**
     * One document, two editors: what the author just left is folded into the one being
     * opened, so switching mode never costs a sentence.
     *
     * A text the visual editor refuses is left exactly as it is: it was never opened
     * there, so the editor holds no copy of it and writing its empty state back would
     * blank the field (collapse() guards the same way, for the same reason).
     */
    private static function carry(Get $get, Set $set, string $name, bool $visual): void
    {
        if (MarkdownRoundTrip::refuses(self::source($get, $name))) {
            return;
        }

        if ($visual) {
            $set($name.'_visual', Markdown::html(self::source($get, $name))->toHtml());

            return;
        }

        $set($name, HtmlToMarkdown::convert(self::visualHtml($get($name.'_visual'))));
    }

    private static function isLongText(string $key): bool
    {
        return preg_match('/^('.implode('|', self::FIELDS).')_(nl|en)$/', $key) === 1;
    }

    /**
     * What the visual editor holds, as html.
     *
     * The editor's state is Tiptap's document (an array of nodes), not html: it is what
     * the toolbar produces and what the editor reads back. Filament renders it, and the
     * rendered html is the input of the conversion back to markdown - one renderer, so a
     * table or a code block the toolbar made converts the same way every time.
     */
    private static function visualHtml(mixed $state): string
    {
        if (is_array($state)) {
            /** @var array<string, mixed> $state */
            return RichContentRenderer::make($state)->toHtml();
        }

        if (! is_string($state) || trim($state) === '') {
            return '';
        }

        $decoded = json_decode($state, true);

        return is_array($decoded) ? RichContentRenderer::make($decoded)->toHtml() : $state;
    }

    private static function source(Get $get, string $name): string
    {
        $value = $get($name);

        return is_string($value) ? $value : '';
    }

    private static function visual(Get $get, string $name): bool
    {
        return $get($name.'_mode') === 'visueel' && ! MarkdownRoundTrip::refuses(self::source($get, $name));
    }

    private static function showsMarkdown(Get $get, string $name): bool
    {
        return ! self::visual($get, $name);
    }

    private static function refused(Get $get, string $name): bool
    {
        return $get($name.'_mode') === 'visueel' && MarkdownRoundTrip::refuses(self::source($get, $name));
    }

    /**
     * Markdown mode's rule: what is stored is what is checked. A body that renders to
     * nothing is refused, because a page of syntax is not a lesson.
     */
    private static function markdownRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            if (mb_strlen($value) > self::MAX_LENGTH) {
                $fail(__('catalog.text_too_long', ['max' => self::MAX_LENGTH]));

                return;
            }

            if (Markdown::rendersToNothing($value)) {
                $fail(__('catalog.markdown_renders_nothing'));
            }
        };
    }

    /**
     * Visual mode's rule: the conversion is the check. What the editor holds has to become
     * markdown that still says something, or the save would blank the field.
     */
    private static function visualRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            $markdown = HtmlToMarkdown::convert(self::visualHtml($value));

            if ($markdown === '') {
                return;
            }

            if (mb_strlen($markdown) > self::MAX_LENGTH) {
                $fail(__('catalog.text_too_long', ['max' => self::MAX_LENGTH]));

                return;
            }

            if (Markdown::rendersToNothing($markdown)) {
                $fail(__('catalog.markdown_renders_nothing'));
            }
        };
    }
}
