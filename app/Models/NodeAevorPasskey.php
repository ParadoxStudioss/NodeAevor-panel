<?php

namespace Pterodactyl\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Laravel\Passkeys\Passkey;

final class NodeAevorPasskey extends Passkey
{
    use HasUuids;

    protected $table = 'nodeaevor_passkeys';
    protected $hidden = ['credential_id', 'credential', 'credential_stamp'];
    protected $appends = [];
}
