<?php

declare(strict_types=1);

/*
 * The sender an instance mails from. It is the address a learner replies to, so it
 * is part of the product's face, not a detail: it lives in .env.example and in the
 * default of config/mail.php, and an instance that forgets to set it must still send
 * from its own domain rather than from a placeholder.
 */
it('sends mail from the instance address', function (): void {
    expect(config('mail.from.address'))->toBe('noreply@vakproef.markmeijerman.nl');
});
