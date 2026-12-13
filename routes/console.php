<?php

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

Artisan::command('relay:member {email} {--name=} {--network=} {--organization=} {--role=coordinator}', function () {
    $fields = Validator::make([
        'email' => $this->argument('email'), 'name' => $this->option('name'),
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
