<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * The identities store: the one place that reads and writes what proves who somebody is.
 *
 * Lives in Shared and not in either context on purpose. The panel may not read the
 * trainee's table and the trainee context may not read the panel's, but both may read
 * this - the address, the password hash and the second factor belong to the person, and a
 * person with two roles has one of each. That is what makes "invite an admin's address to
 * a course" a seat instead of a second account.
 *
 * The two doors are still two rows, and both point here with their own id: a certificate,
 * an enrollment, a route parameter and an API token name a role, never an identity, so
 * none of them changed when the secrets moved.
 */
interface Identities
{
    public function byEmail(string $email): ?Identity;

    public function byId(string $id): ?Identity;

    /**
     * Finds the identity for this address, or creates it, and gives it a hash when one is
     * handed in.
     *
     * A hash of null never clears a password: it is the answer for a role row that has
     * none of its own - a learner's row whose password lives with the identity an admin
     * already had. Wiping it would be a way to take a password away from a door by
     * writing the other one.
     */
    public function claim(string $email, ?string $passwordHash): Identity;

    /**
     * Writes the hash, which is what a set-password link, an accepted invitation and a
     * forgotten password all end in. One row, so one password opens every door the person
     * holds a role on.
     */
    public function setPassword(string $id, ?string $passwordHash): void;

    /**
     * Moves the address, which only an account's removal does: the tombstone frees the
     * real one so the person can be invited again.
     */
    public function rename(string $id, string $email): void;

    /**
     * The doors this identity holds a role on - what one sign-in has to open.
     *
     * @return list<Audience>
     */
    public function audiences(string $id): array;

    /**
     * Whether a door other than this one points at the identity, in any state.
     *
     * The question a removal asks before it touches the sign-in: deleting a learner's row
     * must not take the password, the address or the second factor away from the same
     * person's admin row. One person, two roles, one password - and only the last role may
     * end it.
     */
    public function heldByOthers(string $id, Audience $audience, string $accountId): bool;

    /**
     * After a role row is gone: an identity no door points at is a password nobody can
     * use, and leaving it behind would refuse the address a later invitation.
     */
    public function forgetIfUnclaimed(string $id): void;
}
