<?php

namespace App;

use App\Jobs\ReadReceipt;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Takes in photos, from Telegram or from the web page. */
class Inbox
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /**
     * Keeps the original before anything else can go wrong. A new receipt still has to be read.
     *
     * @return ?Receipt null if it is not a photo; wasRecentlyCreated is false if it was sent before
     */
    public function keep(User $user, string $bytes, ?int $message = null): ?Receipt
    {
        // The type that comes with a file is the sender's word, so look at the bytes instead.
        $extension = self::TYPES[(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)] ?? null;
        if ($extension === null) {
            return null;
        }
        $hash = hash('sha256', $bytes);
        $receipt = $user->receipts()->firstWhere('photo_hash', $hash);
        if ($receipt !== null) {
            // One stuck since a crash is picked up again.
            if ($receipt->status === 'reading' && $receipt->updated_at->lt(now()->subMinutes(10))) {
                $receipt->touch();
                ReadReceipt::dispatch($receipt);
            }

            return $receipt;
        }
        $path = "receipts/$user->id/".Str::ulid().".$extension";
        Storage::disk('local')->put($path, $bytes);

        return $user->receipts()->create(['photo_path' => $path, 'photo_hash' => $hash, 'photo_message_id' => $message]);
    }
}
