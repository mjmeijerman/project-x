<?php

declare(strict_types=1);

/*
 * The panel's own labels. The admin panel is a separate surface from the learner
 * shell: it is translated here, not in the public lang files, because an admin's
 * language is stored per user and has nothing to do with a visitor's cookie.
 *
 * Every key exists in both files - a test keeps nl and en in sync - and a panel label
 * is never a literal in a PHP or Blade file.
 */
return [
    // One row per feature on /admin/features: what it is called, what it does, what a
    // fresh instance does with it, and the two states. Nothing an admin has to infer.
    'features.name' => 'Naam',
    'features.description' => 'Omschrijving',
    'features.state' => 'Aan/Uit',
    'features.default' => 'Standaard',
    'features.default_on' => 'Staat standaard aan',
    'features.default_off' => 'Staat standaard uit',
    'features.on' => 'Aan',
    'features.off' => 'Uit',
    'features.toggle' => 'Wijzigen',
    'features.appearance.label' => 'Weergave',
    'features.appearance.description' => 'Het uiterlijk van deze installatie: merkkleuren, logo en donkere modus.',
    'features.translations.label' => 'Vertalingen',
    'features.translations.description' => 'De teksten van deze installatie aanpassen zonder code te wijzigen.',
    'appearance.title' => 'Weergave',
    'appearance.navigation' => 'Weergave',
    'appearance.save' => 'Opslaan',
    'appearance.saved' => 'Weergave opgeslagen',
    'appearance.invalid' => 'Deze waarden zijn niet geldig',
    'appearance.preview' => 'Voorbeeld',
    'appearance.preview_help' => 'Wat je hier ziet is de echte site: dezelfde onderdelen, dezelfde stijl. Niets wordt bewaard voordat je op Opslaan drukt.',

    'brand.title' => 'Merk',
    'brand.name' => 'Naam',
    'brand.logo' => 'Logo',
    'brand.logo_help' => 'PNG, JPEG of WebP, maximaal 4 MB. Geen SVG: dat is een document dat script kan bevatten.',
    'brand.logo_height' => 'Hoogte van het logo (px)',
    'brand.logo_height_help' => 'Tussen 16 en 96 pixels. Het logo wordt nooit groter gemaakt dan het is.',
    'brand.current_logo' => 'Huidig logo',
    'brand.current_logo_help' => 'Een nieuw logo vervangt dit; verwijderen zet het meegeleverde logo terug.',
    'brand.remove_logo' => 'Logo verwijderen',
    'brand.logo_removed' => 'Logo verwijderd',

    'colours.title' => 'Kleuren',
    'colours.shared' => 'Merkkleuren',
    'colours.shared_help' => 'Deze gelden in beide modi, tenzij je ze per modus aanpast.',
    'colours.surfaces' => 'Oppervlak en tekst',
    'colours.per_mode' => 'Per modus',
    'colours.reset' => 'Terug naar standaard',
    'colours.reset_mode' => 'Deze modus terugzetten',
    'colours.copy_from_light' => 'Gelijk aan licht',
    'colours.shipped' => 'Meegeleverd',
    'colours.override' => 'Wijkt af van de gedeelde waarde',

    'shape.title' => 'Vorm',
    'shape.radius' => 'Afronding (px)',
    'shape.density' => 'Dichtheid',
    'shape.font' => 'Lettertype',
    'shape.mode' => 'Standaardweergave',
    'shape.mode_help' => 'Wat een bezoeker ziet die zelf nog niets koos. "Systeem" volgt de instelling van het apparaat.',

    'contrast.title' => 'Leesbaarheid',
    'contrast.ok' => 'Alle kleurparen halen de richtlijn (WCAG 2.2 AA: 4,5:1 voor tekst, 3:1 voor randen en grote tekst).',
    'contrast.warning' => ':pair haalt de richtlijn niet: :ratio:1, minimaal :minimum:1.',
    'contrast.warning_title' => 'Let op de leesbaarheid',
    'contrast.allowed' => 'Je mag dit opslaan: het is jouw huisstijl, niet onze beslissing.',

    'mode.light' => 'Licht',
    'mode.dark' => 'Donker',
    'mode.system' => 'Systeem volgen',

    'cropper.title' => 'Logo bijsnijden',
    'cropper.help' => 'Sleep het beeld tot het past, kies dan "Gebruik deze uitsnede".',
    'cropper.zoom' => 'Groter of kleiner',
    'cropper.use' => 'Gebruik deze uitsnede',
    'cropper.cancel' => 'Annuleren',
    'cropper.current' => 'Huidig logo bijsnijden',
    'cropper.no_js' => 'Zonder javascript knipt de server het midden uit tot 4:1.',

    'language.label' => 'Taal',
    'language.nl' => 'Nederlands',
    'language.en' => 'English',
    // The translations page: one filter per group of keys, and the group names.
    'translations.group' => 'Groep',
    'translations.group.appearance' => 'Weergave',
    'translations.group.login' => 'Inloggen',
    'translations.group.invitations' => 'Uitnodigingen',
    'translations.group.emails' => 'E-mails',
    'translations.group.courses' => 'Cursussen',
    'translations.group.certificates' => 'Certificaten',
    'translations.group.errors' => 'Fouten',
    'translations.group.other' => 'Overig',
];
