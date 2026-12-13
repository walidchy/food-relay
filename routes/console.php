<?php

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

Artisan::command('relay:member {email} {--name=} {--network=} {--organization=} {--role=coordinator}', function () {
    $fields = Validator::make([
        'email' => Str::lower(trim($this->argument('email'))), 'name' => $this->option('name'),
        'network' => $this->option('network'), 'organization' => $this->option('organization'),
        'role' => $this->option('role'),
    ], [
        'email' => ['required', 'email', 'max:254', 'unique:users,email'],
        'name' => ['required', 'string', 'max:120'],
        'network' => ['required', 'string', 'max:120'],
        'organization' => ['required', 'string', 'max:120'],
        'role' => ['required', Rule::in(['coordinator', 'donor', 'receiver'])],
    ])->validate();

    $password = $this->secret('Account password (12 characters minimum)');
    if (! is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
        $this->error('Enter a password between 12 and 72 bytes.');

        return 1;
    }
    DB::transaction(function () use ($fields, $password) {
        $network = DB::table('networks')->where('name', $fields['network'])->first();
        $networkId = $network ? $network->id : DB::table('networks')->insertGetId(['name' => $fields['network']]);
        $organization = Organization::firstOrCreate(
            ['network_id' => $networkId, 'name' => $fields['organization']],
            ['kind' => $fields['role']],
        );
        if ($organization->kind !== $fields['role']) {
            throw new InvalidArgumentException('This organization already has a different role.');
        }
        User::create([
            'name' => $fields['name'], 'email' => $fields['email'],
            'password' => $password, 'organization_id' => $organization->id,
        ]);
    });

    $this->info('Member created.');

    return 0;
})->purpose('Provision a Food Relay workspace member');

Artisan::command('relay:password {email}', function () {
    $member = User::where('email', trim($this->argument('email')))->first();
    if (! $member) {
        $this->error('No account matches that email address.');

        return 1;
    }

    $password = $this->secret('New password (12 characters minimum)');
    if (! is_string($password) || mb_strlen($password) < 12 || strlen($password) > 72) {
        $this->error('Use at least 12 characters and at most 72 bytes.');

        return 1;
    }
    if ($password !== $this->secret('Confirm new password')) {
        $this->error('The passwords do not match.');

        return 1;
    }

    DB::transaction(function () use ($member, $password) {
        $locked = User::lockForUpdate()->findOrFail($member->id);
        $locked->forceFill([
            'password' => $password,
            'access_version' => $locked->access_version + 1,
            'remember_token' => null,
        ])->save();
    }, 3);
    $this->info('Password changed. The member will need to sign in again.');

    return 0;
})->purpose('Recover a member account from the application host');
