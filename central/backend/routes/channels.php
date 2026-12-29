<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Activité des caisses : tout le réseau, ou une seule société.
Broadcast::channel('central-dashboard', fn (User $user) => $user->allowedCompanyIds() === null);
Broadcast::channel('company.{id}', fn (User $user, $id) => in_array((int) $id, $user->allowedCompanyIds() ?? [(int) $id], true));
