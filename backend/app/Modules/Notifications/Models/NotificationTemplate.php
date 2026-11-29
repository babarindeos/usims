<?php

namespace App\Modules\Notifications\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationTemplate extends Model
{
    use Auditable;

    protected $fillable = ['code', 'channel', 'subject', 'body', 'mandatory', 'active', 'variables', 'updated_by'];

    protected function casts(): array
    {
        return ['mandatory' => 'boolean', 'active' => 'boolean', 'variables' => 'array'];
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Placeholder names used in a text, e.g. ['name', 'link']. */
    public static function placeholders(?string $text): array
    {
        preg_match_all('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i', (string) $text, $m);

        return array_values(array_unique($m[1]));
    }

    /** The placeholders the sending code supplies; recorded from the original text before the first edit. */
    public function allowedVariables(): array
    {
        return $this->variables ?? array_values(array_unique([...self::placeholders($this->subject), ...self::placeholders($this->body)]));
    }

    /** Replace {{ key }} placeholders; values are plain text. */
    public static function render(?string $text, array $data): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i',
            fn ($m) => (string) data_get($data, $m[1], ''), (string) $text);
    }
}
