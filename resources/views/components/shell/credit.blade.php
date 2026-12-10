{{--
    Who built this: one quiet line in the footer of every page a person can reach.

    It names the *domain*, not the person: `markmeijerman.nl` is what a reader can open,
    remember and type, and it is the one address that survives a change of name. The
    sentence comes from `trainee.shell.credit` and carries its own anchor, so a translator
    sees the whole line at once and the address cannot drift away from the link it belongs
    to. What the panel lets an admin change is a translation like any other, and an
    override is text, never markup - the same line the style editor draws. So the value is
    escaped here and only the shipped anchor is put back as a real link: an override
    translates the words and cannot put a tag on a learner's page. A translator who mangles
    the anchor gets the words without a link, never broken markup.

    No class, no new token, no second type scale: `.shell-footer` already carries the size
    and the muted colour, and `.shell-footer a` already draws the underline in the brand
    colour. The brand stays the subject of the footer; this is the line under it. The
    panel has no `.shell-footer`, so `filament/panel-credit.blade.php` wraps this same
    component and lends it the panel's own type step and surface colour.
--}}
@php($credit = e(__('trainee.shell.credit')))
@php($anchor = '<a href="https://markmeijerman.nl" target="_blank" rel="noopener noreferrer">markmeijerman.nl</a>')
<p>{!! str_replace(e($anchor), $anchor, $credit) !!}</p>
