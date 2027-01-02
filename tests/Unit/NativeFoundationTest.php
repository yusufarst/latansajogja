<?php

// COMMON-STANDARD §0.3. Approve an upstream update explicitly, separately from application styling.
it('preserves the adopted native assets, import order, local fonts and licenses', function () {
    $expected = [
        'adapt.css' => '487259dc5d0f5e85e2aa48e3679267fb4d2e3527417ef34408a6e0f1bbff7097',
        'foundation/assets.css' => 'a7c7867fd399316690507786dca1686a2b9e8d9f7e62c25138925e8efa985043',
        'foundation/design/INTER-LICENSE.txt' => '3b0a5fca3d17942cde889069889dedbbbd075e9b599968c82a95f4d944e9b345',
        'foundation/design/JETBRAINS-MONO-LICENSE.txt' => '403581b69dac5cff4079205e01c6b467e56af449ecbd7247693ddb1baafa005b',
        'foundation/design/LUCIDE.txt' => 'b495047bd93a9b06913511076f504daba17d5bbeb3e0650f3bb53a4220329c57',
        'foundation/design/OFL.txt' => 'e07fd1167c2aaaa6fb965dd66e1e73b13c9c95b76b2d648b6e938780f30b37af',
        'foundation/design/inter.woff2' => '3100e775e8616cd2611beecfa23a4263d7037586789b43f035236a2e6fbd4c62',
        'foundation/design/jakarta.woff2' => '153fc85b70298beeb1d61a5f723331649e7f23bb77302a66e61cb3e2fbdb5e79',
        'foundation/design/jetbrains-mono.woff2' => '18be452724bfdc236c074ca94a249a7f41a86752c7d04ab258ce9ed5651f6a7e',
        'foundation/meja.css' => 'be2d6667300b5434b95465fc3006718c15b5adf8c91e72d56300a3f438e52a05',
        'foundation/org.css' => 'f7e14d65f994742a52724d3ee8432c563640c09d7fe6540e5b4f38a035b6f39f',
        'foundation/ringkas-kartu.css' => '9142c6d3ee04f141ee418266012fc13f7c36a90c6a249139a26dcceb58395837',
        'foundation/ringkas-rev08.css' => 'fb3be753dfb823565c7bb763c970f3765f007e619b9e467b92745602160e4c9b',
        'foundation/ringkas-tata.css' => '426a7954ce7ab37f296505a3b1e5c94370b406e56b4e472fa5b0825ccfa66910',
        'foundation/ringkas.css' => '1246366f7595d1c1aa8d84416c22f12d4737cd1b24e78e75323cff0a413a3ee1',
        'foundation/styles.css' => 'd90af918d812dd93554407c166cb3522f4fb6e615db6e16ed6a6635b7e9564fa',
        'foundation/tema.css' => '7d210bbec177e1485b65f933069ef89e3244d2438c07ba9db07b09cb1d4423cc',
        'foundation/warehouse.css' => '78d45607f8c62f4cbfc65ff8db8be525f840395f081ddd0685ea7d8e6ebaec97',
        'integration/native.css' => 'ceeae57924b27604cff8778b54772fbc86ec80ab160d99c3fbedfe065432a76b',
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
