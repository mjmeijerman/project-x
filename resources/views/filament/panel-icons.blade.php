{{--
    The tab icon the panel links, in the same three states the pages link.

    Filament takes one favicon and renders one link, from the layout, at the values the
    request that served the page saw - so an admin who uploaded a new square got it in the
    tab on their next visit and not before. The links are rendered here instead, from the
    list `PublicIcon` decides (an uploaded favicon, else the logo's square renditions, else
    the shipped icon), which is the same list every page in the instance links: one renderer,
    one list, nothing to keep in step.

    @var list<array{rel: string, type: string, sizes: string|null, href: string}> $faviconLinks
--}}
<x-shell.icons :links="$faviconLinks" />
