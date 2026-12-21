<?php

use App\Domains\Operations\Device;
use App\Domains\Operations\DeviceProfile;
use App\Domains\Staff\Capability;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Várólista: aktív munkatárs a waiting-room.manage joggal (munkamenet).
Broadcast::channel('waiting-room.queue', fn (User $user): bool => $user->active && $user->hasPermissionTo(Capability::WaitingRoomManage), ['guards' => ['web']]);

// Kijelző: párosított, vissza nem vont kijelzőtablet (eszközsüti). A visszavontat már a guard kiszűri.
Broadcast::channel('waiting-room.display', fn (Device $device): bool => $device->profile === DeviceProfile::Display, ['guards' => ['device']]);
