<?php

declare(strict_types=1);

/*
 * The favicon control's own copy (appearance page, "Huidige favicon").
 *
 * Its own file and not `panel.php`: the panel's strings are held by another worker this
 * round, and a new group is a new name nobody can collide with. The three words for the
 * tab, the bookmark and the phone live in `panel.brand.favicon_preview_*` and are read
 * from there - one word per concept, wherever the string is rendered.
 */
return [
    // Under the square: the one thing this control promises, and the thing the crop-free
    // upload does (a non-square file is contained, never cropped or stretched).
    'frame_caption' => 'Zo ziet je favicon eruit: één vierkant, ook als je bestand niet vierkant is.',

    // Over the four previews: they are drawn at their own pixel size, not scaled up.
    'sizes_caption' => 'Op ware grootte:',

    // The tab on a 2x display. The 16px tab and the 96px bookmark and the 180px home
    // screen icon keep the panel's words for them.
    'preview_tab_2x' => 'Tabblad (2×)',
];
