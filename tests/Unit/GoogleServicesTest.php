<?php

declare(strict_types=1);

use Google\Client;
use Google\Service\Drive;

/**
 * Composer deletes every Google service that composer.json does not list under
 * extra.google/apiclient-services: they are 36,000 files in each release.
 */
describe('GoogleServices', function (): void {
    describe('cleanup', function (): void {
        it('should keep the Drive service the google disk is built on', function (): void {
            expect((new Drive(new Client))->files)->toBeInstanceOf(Drive\Resource\Files::class)
                ->and(new Drive\DriveFile)->toBeInstanceOf(Drive\DriveFile::class)
                ->and(new Drive\FileList)->toBeInstanceOf(Drive\FileList::class)
                ->and(new Drive\Permission)->toBeInstanceOf(Drive\Permission::class);
        });
    });
});
