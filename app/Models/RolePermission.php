<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_role_permission`: one permission ("invoice.print", "page.dailyreport",
 * see App\Support\Permissions) granted to one role.
 */
class RolePermission extends Model
{
    protected $table = 'tbl_role_permission';

    public $timestamps = false;

    protected $guarded = [];

    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id', 'id');
    }
}
