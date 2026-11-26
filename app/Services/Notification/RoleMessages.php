<?php

namespace App\Services\Notification;

use App\Integrations\WhatsApp\WhatsAppClient;
use App\Queries\Notification\NotificationQuery;
use App\Support\LegacyIds;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A WhatsApp text to every active, approved staff member of a role (CI3 Notification::savewhatsappmessage): one gateway
 * call to the comma-joined "+91" numbers, and CI3's whatsappmessage row when the gateway accepts it. Staff without a
 * usable 10-digit mobile number are left out (CI3 sent "+91" with an empty number) and shown in the preview (NT3).
 */
final class RoleMessages
{
    public function __construct(private readonly NotificationQuery $query, private readonly WhatsAppClient $whatsapp) {}

    /** "+91" and the 10 digits of an Indian mobile number (spaces, dashes and a leading 91 / +91 are tolerated), or null. */
    public static function mobile(?string $number): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $number);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) === 1 ? '+91'.$digits : null;
    }

    /** @return array{to: Collection<int, object>, missing: Collection<int, object>} who gets it, who is left out */
    public function recipients(int $roleId): array
    {
        [$to, $missing] = $this->query->audienceOf($roleId)->partition(fn ($s) => self::mobile($s->mobile_number) !== null);

        return ['to' => $to->values(), 'missing' => $missing->values()];
    }

    /** @return int how many numbers it went to (0: nobody to reach, nothing sent); -1 when the gateway refused it */
    public function send(int $roleId, string $text): int
    {
        $numbers = $this->recipients($roleId)['to']->map(fn ($s) => self::mobile($s->mobile_number))->unique()->values();
        if ($numbers->isEmpty()) {
            return 0;
        }
        if (! $this->whatsapp->sendChat($numbers->implode(','), $text)) {
            return -1;
        }
        LegacyIds::insert('whatsappmessage', 'message_id', fn (int $id) => DB::table('whatsappmessage')->insert([
            'message_id' => $id, 'role_id' => $roleId, 'description' => $text, 'message' => '',
            'added_date' => now()->format('Y-m-d H:i:s'), 'status' => 1,
        ]));

        return $numbers->count();
    }

    /** @return Collection<int, object> the latest role messages, with their role names */
    public function recent(int $limit = 6): Collection
    {
        return DB::table('whatsappmessage as w')->leftJoin('roles as r', 'r.id', '=', 'w.role_id')
            ->orderByDesc('w.added_date')->orderByDesc('w.message_id')->limit($limit)
            ->get(['w.description', 'w.added_date', 'r.role_name']);
    }
}
