<?php

declare(strict_types=1);

/*
 * The panel's own English labels. Same keys as lang/nl/panel.php: the files decide which
 * keys exist, and a test keeps the two in sync so a missing label is a failing gate
 * instead of a raw key on screen.
 */
return [
    // One row per feature on /admin/features: what it is called, what it does, what a
    // fresh instance does with it, and the two states. Nothing an admin has to infer.
    'features.name' => 'Name',
    'features.description' => 'Description',
    'features.state' => 'Enabled',
    'features.default' => 'Default',
    'features.default_on' => 'On by default',
    'features.default_off' => 'Off by default',
    'features.on' => 'On',
    'features.off' => 'Off',
    'features.toggle' => 'Change',
    'features.appearance.label' => 'Appearance',
    'features.appearance.description' => 'What this installation looks like: brand colours, logo and dark mode.',
    'features.translations.label' => 'Translations',
    'features.translations.description' => 'Adjust this installation\'s copy without changing code.',
    'appearance.title' => 'Appearance',
    'appearance.navigation' => 'Appearance',
    'appearance.save' => 'Save',
    'appearance.saved' => 'Appearance saved',
    'appearance.invalid' => 'These values are not valid',
    'appearance.preview' => 'Preview',
    'appearance.preview_help' => 'What you see here is the real site: the same blocks, the same styles. Nothing is stored until you press Save.',

    'brand.title' => 'Brand',
    'brand.name' => 'Name',
    'brand.logo' => 'Logo',
    'brand.logo_help' => 'PNG, JPEG or WebP, 4 MB at most. No SVG: that is a document that can carry script.',
    'brand.logo_height' => 'Logo height (px)',
    'brand.logo_height_help' => 'Between 16 and 96 pixels. A logo is never scaled up beyond its own size.',
    'brand.current_logo' => 'Current logo',
    'brand.current_logo_help' => 'A new logo replaces this one; removing it brings back the shipped logo.',
    'brand.remove_logo' => 'Remove logo',
    'brand.logo_removed' => 'Logo removed',

    'colours.title' => 'Colours',
    'colours.shared' => 'Brand colours',
    'colours.shared_help' => 'These apply to both modes, unless you change them per mode.',
    'colours.surfaces' => 'Surface and text',
    'colours.per_mode' => 'Per mode',
    'colours.reset' => 'Back to the shipped value',
    'colours.reset_mode' => 'Reset this mode',
    'colours.copy_from_light' => 'Same as light',
    'colours.shipped' => 'Shipped',
    'colours.override' => 'Differs from the shared value',

    'shape.title' => 'Shape',
    'shape.radius' => 'Rounding (px)',
    'shape.density' => 'Density',
    'shape.font' => 'Font',
    'shape.mode' => 'Default mode',
    'shape.mode_help' => 'What a visitor who has not chosen yet sees. "System" follows the device setting.',

    'contrast.title' => 'Readability',
    'contrast.ok' => 'Every colour pair clears the guideline (WCAG 2.2 AA: 4.5:1 for text, 3:1 for borders and large text).',
    'contrast.warning' => ':pair does not clear the guideline: :ratio:1, at least :minimum:1 is needed.',
    'contrast.warning_title' => 'Mind the readability',
    'contrast.allowed' => 'You may save this anyway: it is your house style, not our decision.',

    'mode.light' => 'Light',
    'mode.dark' => 'Dark',
    'mode.system' => 'Follow the system',

    'cropper.title' => 'Crop the logo',
    'cropper.help' => 'Drag the image until it fits, then choose "Use this crop".',
    'cropper.zoom' => 'Larger or smaller',
    'cropper.use' => 'Use this crop',
    'cropper.cancel' => 'Cancel',
    'cropper.current' => 'Crop the current logo',
    'cropper.no_js' => 'Without javascript the server cuts the middle out to 4:1.',

    'language.label' => 'Language',
    'language.nl' => 'Dutch',
    'language.en' => 'English',
    // The translations page: one filter per group of keys, and the group names.
    'translations.group' => 'Group',
    'translations.group.appearance' => 'Appearance',
    'translations.group.login' => 'Sign in',
    'translations.group.invitations' => 'Invitations',
    'translations.group.emails' => 'Emails',
    'translations.group.courses' => 'Courses',
    'translations.group.certificates' => 'Certificates',
    'translations.group.errors' => 'Errors',
    'translations.group.other' => 'Other',
];
