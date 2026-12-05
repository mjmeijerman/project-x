<?php

declare(strict_types=1);

/*
 * One key, on purpose: the temporary upload ceiling.
 *
 * Two ceilings, two jobs, and they must not be the same number:
 *
 *   this one    the transport. A file has to survive the upload request at all, so the
 *               limit here is PHP's own - docker/php.ini uploads 16 MB - and nothing
 *               else. Livewire's default is 12 MB, which happens to equal the product's
 *               ceiling and is therefore the one rule that could fire *instead* of ours.
 *   the field   12 MB (Raster::MAX_UPLOAD_KILOBYTES). This is the product rule, and it
 *               is the one that has to answer, because its sentence names the ceiling in
 *               megabytes, in the admin's own language, and says the cropping and the
 *               shrinking are ours (tests/Functional/Admin/BrandUploadSizeTest.php).
 *
 * When the transport was the stricter of the two, a 13 MB file was refused by Livewire
 * with "The favicon field must not be greater than 12288 kilobytes": a number nobody
 * reads in a language nobody here chose, for a rule about a field it was not about. So
 * the transport is looser than the product, deliberately, and a test pins both.
 *
 * The rest of Livewire's configuration is left to the package: `mergeConfigFrom()` merges
 * top-level keys, so only this array is replaced and every other default still applies.
 */
return [
    'temporary_file_upload' => [
        'disk' => null,
        'rules' => ['required', 'file', 'max:16384'],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],
];
