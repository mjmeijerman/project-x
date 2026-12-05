<?php

declare(strict_types=1);

use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Storage;

/*
 * One root for the whole gate.
 *
 * `Storage::fake()` appends `_test_{token}` to a disk's configured root, which is why the
 * public disk is per-worker already. The disk Livewire names under APP_ENV=testing is not
 * faked by most tests - it is a real directory under storage/framework/testing - so every
 * parallel worker wrote its temporary uploads into the same tree.
 *
 * That is a race the framework knows about and cannot close: Livewire's
 * `WithFileUploads::cleanupOldUploads()` lists the directory, checks `exists()`, and then
 * calls `lastModified()`. Between those two calls a neighbouring worker that has finished
 * with its file deletes it, and Flysystem answers
 *
 *   Unable to retrieve the last_modified for file at location: livewire-tmp/....
 *   filemtime(): stat failed for .../livewire-tmp/....
 *
 * as an `UnableToRetrieveMetadata` 500 in whichever upload happened to be in flight. The
 * guard is not the bug; the shared root is. Each worker gets its own.
 */

it('writes temporary uploads into a root of its own, not the shared one', function (): void {
    $token = ParallelTesting::token();

    if ($token === null || $token === false || $token === '') {
        $this->markTestSkipped('A serial run has nobody to share the disk with; the browser journey needs the shared root.');
    }

    $shared = storage_path('framework/testing/disks/tmp-for-tests');
    $root = config('filesystems.disks.tmp-for-tests.root');

    expect($root)->toBeString()
        ->and($root)->toEndWith('_test_'.$token, sprintf('worker %s writes into %s', $token, (string) $root))
        ->and($root)->not->toBe($shared);

    // And the disk really is pointed there: a file written now is in this worker's root
    // and in nobody else's - not in the shared tree the browser journey also uses.
    Storage::disk('tmp-for-tests')->put($name = 'probe-'.$token.'.txt', 'this worker');

    expect(file_exists($root.'/'.$name))->toBeTrue()
        ->and(file_exists($shared.'/'.$name))->toBeFalse();

    Storage::disk('tmp-for-tests')->delete($name);
});
