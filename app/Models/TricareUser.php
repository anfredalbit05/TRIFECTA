<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable([
    'BranchID',
    'username',
    'password',
    'lastname',
    'firstname',
    'middlename',
    'gender',
    'civilstatus',
    'birthdate',
    'contactno',
    'address',
    'occupation',
    'beneficiary',
    'email',
    'RoleID',
    'position',
    'status',
])]
#[Hidden([
    'password',
    'remember_token',
])]
class TricareUser extends Authenticatable
{
    protected $table = 'tricare_users';

    protected $primaryKey = 'UserID';

    protected function casts(): array
    {
        return [
            'birthdate' => 'date',
            'password' => 'hashed',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'BranchID', 'BranchID');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'RoleID', 'RoleID');
    }
}
