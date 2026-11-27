<?php

use App\Support\LegacyUploads;

/**
 * Livewire stores a file the moment it is chosen, before any form rule runs. Its own defaults (12 MB, 60 a minute)
 * let a signed-in person fill the disk; the temporary store takes no more than any form accepts (security review S21).
 */
it('accepts temporary uploads no larger than the largest file a form takes, at most 20 a minute', function () {
    expect(config('livewire.temporary_file_upload.rules'))->toBe(['required', 'file', 'max:'.LegacyUploads::MAX_KB])
        ->and(config('livewire.temporary_file_upload.middleware'))->toBe('throttle:20,1')
        ->and(config('livewire.temporary_file_upload.max_upload_time'))->toBe(5)
        ->and(config('livewire.temporary_file_upload.cleanup'))->toBeTrue();
});
