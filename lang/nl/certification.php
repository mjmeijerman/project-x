<?php

declare(strict_types=1);

return [
    'title' => 'Certificaten',
    'holder' => 'Deelnemer',
    'course' => 'Cursus',
    'issued' => 'Uitgegeven',
    'number' => 'Certificaatnummer',
    'revoke' => 'Intrekken',
    'reason' => 'Reden',
    'revoked' => 'Ingetrokken',
    'revoked_on' => 'Dit certificaat is ingetrokken op :date en is niet meer geldig.',
    'check' => 'Deze pagina hoort bij certificaatnummer :number. Klopt dat nummer niet met het certificaat dat je hebt, dan is het certificaat niet geldig.',

    /*
     * The sample on the front door: the shape of a certificate, drawn from this instance's
     * own tokens, carrying a reference that is not in the register. The values are words like
     * any other, so an instance reads its own language and can override them.
     */
    'sample' => [
        'title' => 'Zo ziet een certificaat eruit',
        'badge' => 'Voorbeeld',
        'holder' => 'Een deelnemer',
        'course' => 'Voorbeeldcursus',
        'issued' => '1 januari 2026',
        'number' => 'CERT-2026-VOORBEELD',
        'note' => 'Een echt certificaat draagt de naam van de deelnemer, de cursus, de datum en een nummer waarmee iedereen het kan controleren.',
    ],
];
