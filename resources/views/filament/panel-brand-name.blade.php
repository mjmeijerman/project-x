{{--
    The instance's name, under the logo.

    Filament renders the logo *instead of* the name once a panel has one
    (`x-filament-panels::logo` picks `filled($brandLogo)`), so an instance that uploaded a
    wordmark had its own name nowhere on the admin page - the operator report that started
    this. This hook puts the name back, under the logo in the top bar, at the panel's own
    type scale.

    The bar keeps its height: both parts are capped and the name ellipses, so a long name
    or a very wide wordmark loses its tail instead of pushing the bar's neighbours. No
    name is rendered when there is no logo, because Filament already draws one then.
--}}
@php
    $tokens = app(\Vakproef\Shared\Application\Appearance\CurrentAppearance::class)->tokens();
    $logo = app(\Vakproef\Shared\Infrastructure\Theme\PublicLogo::class)->url($tokens->logo);
@endphp

@if ($logo !== null)
    <span class="vp-panel-brand" data-panel-brand title="{{ $tokens->brand }}">{{ $tokens->brand }}</span>

    <style>
        /* Logo above, name below: the two are one brand block, not two items in a row. */
        .fi-topbar-start {
            flex-direction: column;
            align-items: flex-start;
            gap: 0;
            min-width: 0;
            max-width: 14rem;
        }

        .fi-topbar-start .fi-logo {
            margin-inline-start: 0;
            margin-bottom: 0;
            max-width: 12rem;
            min-width: 0;
            object-fit: contain;
        }

        .vp-panel-brand {
            display: block;
            max-width: 12rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: var(--text-xs);
            line-height: var(--text-xs--line-height);
            font-weight: var(--font-weight-medium);
            color: var(--gray-500, currentColor);
        }

        .dark .vp-panel-brand {
            color: var(--gray-400, currentColor);
        }
    </style>
@endif
