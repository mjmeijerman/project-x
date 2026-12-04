<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/*
 * A policy answers a question about an account, and the account is a token's account or a
 * session's account - never "the model row exists".
 *
 * Every policy in this application used to say `return $user->exists`, which was true for
 * the one account kind a test could fake and meaningless for an API caller: the value is
 * a property of how the row was loaded, not of who is calling. Two rules keep it gone -
 * the answer comes from the account's kind, and no policy names the framework's throwaway
 * User model, because a policy that type-hints it cannot see an admin or a learner at all.
 */

it('never decides anything from the row-loading state of an account', function (): void {
    $checked = 0;

    foreach (File::allFiles(base_path('src')) as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php' || ! str_ends_with($file->getFilename(), 'Policy.php')) {
            continue;
        }

        $checked++;

        $this->assertDoesNotMatchRegularExpression(
            '/->exists\b/',
            $file->getContents(),
            sprintf('%s decides from $user->exists, which says how the row was loaded, not who is calling', $file->getPathname()),
        );
    }

    expect($checked)->toBeGreaterThan(2);
});

it('never names the framework User model in a policy', function (): void {
    foreach (File::allFiles(base_path('src')) as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php' || ! str_ends_with($file->getFilename(), 'Policy.php')) {
            continue;
        }

        $this->assertDoesNotMatchRegularExpression(
            '/App\\\\Models\\\\User\b/',
            $file->getContents(),
            sprintf('%s authorises the framework User, which is neither account kind', $file->getPathname()),
        );
    }
});

it('says which account kinds may act, in the signature', function (): void {
    // The union type is the decision, and it is also a guard against a 500: the gate does
    // not check a policy method's parameter type, so a narrowed `AdminUser $user` asked
    // about a learner would raise a TypeError instead of refusing.
    foreach (File::allFiles(base_path('src')) as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php' || ! str_ends_with($file->getFilename(), 'Policy.php')) {
            continue;
        }

        $this->assertStringContainsString(
            'AdminUser|TraineeUser $user',
            $file->getContents(),
            sprintf('%s does not say which account kinds it answers for', $file->getPathname()),
        );
    }
});
