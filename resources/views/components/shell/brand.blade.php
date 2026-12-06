{{--
    The instance's name, in the one shape both places that show a brand use.

    The public header and the panel's top bar show the same words, so this is one
    component reading one rule (`components/shell/brand-styles.blade.php`) rather than a
    second copy with its own type - and the second copy is exactly what went wrong: the
    admin bar drew grey, lower-case, untracked text beside a logo the public header draws
    as the brand, in the brand's type.

    The class keeps the name it has always had, because a functional test pins the
    panel's markup word for word (`tests/Functional/Panel/PanelChromeTest.php`); the data
    attribute is what the appearance page's own live swap rewrites after a save.
--}}
@props(['name'])

<span {{ $attributes->class('vp-panel-brand') }} data-panel-brand title="{{ $name }}">{{ $name }}</span>
