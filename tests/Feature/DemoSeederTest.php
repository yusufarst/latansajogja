<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;

test('the demo seeder creates only synthetic accounts and refuses production', function () {
    putenv('DEMO_PASSWORD=kata-sandi-demo-uji');
    $this->seed(DemoSeeder::class);
    putenv('DEMO_PASSWORD');

    $user = User::query()->where('email', 'owner1@example.test')->sole();
    expect(Hash::check('kata-sandi-demo-uji', $user->password))->toBeTrue()
        ->and(str_ends_with($user->email, '@example.test'))->toBeTrue();

    app()['env'] = 'production';
    expect(fn () => (new DemoSeeder)->run())->toThrow(RuntimeException::class);
    app()['env'] = 'testing';
})->group('T-SEC-05');
