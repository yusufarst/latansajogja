<?php

// The source sprite and vendor sheets must survive Windows checkouts and Linux releases.
it('pins the direct shell, verifies all native symbols and resolves its local dependencies', function () {
    $root = base_path('public/jogja');
    $text = static fn (string $path): string => str_replace("\r\n", "\n", file_get_contents($path));
    $html = $text(base_path('resources/jogja/index.html'));
    $expected = [
        'foundation/assets.css' => '81c3f66662057785bd8b959c70530d817c16c3264d905a0680a6b9f1a957b269',
        'foundation/design/INTER-LICENSE.txt' => '3b0a5fca3d17942cde889069889dedbbbd075e9b599968c82a95f4d944e9b345',
        'foundation/design/inter.woff2' => '3100e775e8616cd2611beecfa23a4263d7037586789b43f035236a2e6fbd4c62',
        'foundation/design/jakarta.woff2' => '153fc85b70298beeb1d61a5f723331649e7f23bb77302a66e61cb3e2fbdb5e79',
        'foundation/design/JETBRAINS-MONO-LICENSE.txt' => '403581b69dac5cff4079205e01c6b467e56af449ecbd7247693ddb1baafa005b',
        'foundation/design/jetbrains-mono.woff2' => '18be452724bfdc236c074ca94a249a7f41a86752c7d04ab258ce9ed5651f6a7e',
        'foundation/design/LUCIDE.txt' => 'b495047bd93a9b06913511076f504daba17d5bbeb3e0650f3bb53a4220329c57',
        'foundation/meja.css' => 'af8231c0df65667a58ea536c0de7b12a0083a416c3765c522a0525b8bc042af5',
        'foundation/org.css' => '9ffbb60a5c6d0a4ba38737dab4d2a1422da56442cf00afa94f32509b9fa7a038',
        'foundation/ringkas-kartu.css' => '66c7664d46523d4a9c2f797f852f25c1e3d6c729d652dcc22cf9226a01ab444f',
        'foundation/ringkas-rev08.css' => '11b9c91ee69d190457bfd1d406f376a8dead83b0250751ff0787c68781ada493',
        'foundation/ringkas-tata.css' => '9151d669bbebb257ad7a71ab13ee9c5c96ac0f42e5699e7aad5ba7b0e91999e5',
        'foundation/ringkas.css' => 'f352c0d4d2652804db3e45c8adbb76a6e499e41ecb18ab800f79fc1709def3c8',
        'foundation/styles.css' => '957dd99243abe84eace7b0f197a99bd00f8c8a1ca61bfddff53e95d38d7dfdca',
        'foundation/tema.css' => '54bf3f8bfb3f9639c58edfb94c99ee78db19032552f0ef267224dc92f8e103cd',
        'foundation/v3.css' => 'b03cb9ebea27452cf83847702735b7b84e6687c47023f6014dc46c4753b9db3e',
        'foundation/warehouse.css' => '76d9cf8b6ab44251f8c81a1303aa0cafb85f766fe5a03148564aef9983826f49',
    ];
    foreach ($expected as $relative => $digest) {
        $path = $root.'/'.$relative;
        $actual = str_ends_with($path, '.woff2') ? hash_file('sha256', $path) : hash('sha256', $text($path));
        expect($actual)->toBe($digest, $relative);
    }
    expect(hash('sha256', $html))->toBe('d880fdfb55d3c403721edc46f2ebed44f7d64ad0bc8e58187e7ef8c082121e2c');
    preg_match_all('~<symbol[\s\S]*?</symbol>~', $html, $symbols);
    expect($symbols[0])->toHaveCount(133);
    expect(hash('sha256', implode("\n", $symbols[0])))->toBe('44213a41a4d23762a53e0a8b7c3bc80b7cd35912dee8404a834b736344a38888');

    preg_match_all('~(?:src|href)="([a-z0-9/.-]+\.(?:js|css))"~', $html, $matches);
    $assets = $matches[1];
    expect($assets)->toHaveCount(34);
    foreach ($assets as $name) {
        expect(is_file($root.'/'.$name))->toBeTrue($name);
    }
    expect($assets[0])->toBe('foundation/styles.css');
    expect(end($assets))->toBe('start.js');
    expect($html)->toContain("connect-src 'self'", "form-action 'self'", "base-uri 'none'")
        ->not->toContain('demo.js', 'Simulasi lokal', 'file:', 'src="http', '<iframe', '@inertia', 'role-switcher');
})->group('T-UI-01');
