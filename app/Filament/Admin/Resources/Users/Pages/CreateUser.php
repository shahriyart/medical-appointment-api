<?php

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Filament\Admin\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    // role عمداً fillable نیست، پس مستقیم مقداردهی می‌شود.
    protected function handleRecordCreation(array $data): Model
    {
        $role = $data['role'];
        unset($data['role']);

        $user = new User($data);
        $user->forceFill(['role' => $role, 'phone_verified_at' => now()])->save();

        return $user;
    }
}
