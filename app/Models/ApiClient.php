<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'name',
    'client_id',
    'secret_hash',
    'enabled',
    'last_used_at',
    'request_count',
])]
class ApiClient extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'last_used_at' => 'immutable_datetime',
            'request_count' => 'integer',
        ];
    }
}
