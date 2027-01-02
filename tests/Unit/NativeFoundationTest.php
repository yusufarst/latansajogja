<?php

// COMMON-STANDARD §0.3. Approve an upstream update explicitly, separately from application styling.
it('preserves the adopted native assets, import order, local fonts and licenses', function () {
    $expected = [
        'domain.css' => '05a3d13352e3d48da3d9062ceba0902a8189d7c46e47ef06e79c9249f7689099',
        'foundation/assets.css' => '81c3f66662057785bd8b959c70530d817c16c3264d905a0680a6b9f1a957b269',
        'foundation/design/INTER-LICENSE.txt' => '3b0a5fca3d17942cde889069889dedbbbd075e9b599968c82a95f4d944e9b345',
        'foundation/design/JETBRAINS-MONO-LICENSE.txt' => '403581b69dac5cff4079205e01c6b467e56af449ecbd7247693ddb1baafa005b',
        'foundation/design/LUCIDE.txt' => 'b495047bd93a9b06913511076f504daba17d5bbeb3e0650f3bb53a4220329c57',
        'foundation/design/OFL.txt' => 'e07fd1167c2aaaa6fb965dd66e1e73b13c9c95b76b2d648b6e938780f30b37af',
        'foundation/design/inter.woff2' => '3100e775e8616cd2611beecfa23a4263d7037586789b43f035236a2e6fbd4c62',
        'foundation/design/jakarta.woff2' => '153fc85b70298beeb1d61a5f723331649e7f23bb77302a66e61cb3e2fbdb5e79',
        'foundation/design/jetbrains-mono.woff2' => '18be452724bfdc236c074ca94a249a7f41a86752c7d04ab258ce9ed5651f6a7e',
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
        'integration/native.css' => 'e1a5594e19f1a9e436f1dea84a9e2e14c27ab8e4ba9643453e2ea1622f12fdd6',
    ];
    $root = resource_path('css/native');
    $actual = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        $contents = file_get_contents($file->getPathname());
        $actual[$path] = hash('sha256', str_ends_with($path, '.woff2') ? $contents : str_replace("\r\n", "\n", $contents));
    }
    ksort($actual);
    expect($actual)->toBe($expected);
});

it('T-UI-01 keeps the approved inline symbol geometry without a script or a network request', function () {
    $symbols = str_replace("\r\n", "\n", file_get_contents(resource_path('views/workspace-symbols.blade.php')));
    expect(hash('sha256', $symbols))->toBe('3b8b5501a187ef9c954a0c16e62914cf7ff1ece6734d6ed4f35e383abb93c9f5');
    expect(substr_count($symbols, '<symbol id="ic-'))->toBe(133);
});
