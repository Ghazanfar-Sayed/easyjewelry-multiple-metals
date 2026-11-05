<?php

namespace App\Models;

use App\Services\IpBlocking\Countries;
use Illuminate\Database\Eloquent\Model;

/**
 * One IP Blocking rule (port-era, tbl_ip_rule): Block or Allow a single IP, a range or a country.
 * Saving or deleting a rule through App\Services\IpBlocking\IpBlocker::save() / delete() also
 * checks the admin does not lock themselves out and clears the cached rule set.
 *
 * @property int $id
 * @property string $action
 * @property string $type
 * @property string $value
 * @property string $note
 * @property bool $active
 * @property int $hits
 */
class IpRule extends Model
{
    public const BLOCK = 'block';

    public const ALLOW = 'allow';

    public const TYPE_IP = 'ip';

    public const TYPE_RANGE = 'range';

    public const TYPE_COUNTRY = 'country';

    public const ACTIONS = [self::BLOCK => 'Block', self::ALLOW => 'Allow'];

    public const TYPES = [self::TYPE_IP => 'Single IP', self::TYPE_RANGE => 'IP range', self::TYPE_COUNTRY => 'Country'];

    protected $table = 'tbl_ip_rule';

    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean',
        'hits' => 'integer',
        'last_hit_at' => 'datetime',
    ];

    /** "AE — United Arab Emirates" for a country rule, the address / range otherwise. */
    public function label(): string
    {
        return $this->type === self::TYPE_COUNTRY
            ? $this->value.' — '.Countries::name($this->value)
            : $this->value;
    }
}
