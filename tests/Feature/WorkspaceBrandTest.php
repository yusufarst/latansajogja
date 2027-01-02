<?php

use App\Support\WorkspaceBrand;

it('resolves the two runtime PNGs independently and rejects invalid runtime marks', function () {
    $png = function (int $red): string {
        $image = imagecreatetruecolor(2, 2);
        imagefill($image, 0, 0, imagecolorallocate($image, $red, 100, 25));
        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    };
    $color = $png(10);
    $white = $png(240);
    config(['branding.color_png' => $color, 'branding.white_png' => $white]);
    expect(WorkspaceBrand::mark(false))->toBe('data:image/png;base64,'.$color)
        ->and(WorkspaceBrand::mark())->toBe('data:image/png;base64,'.$white);
    config(['branding.color_png' => base64_encode('<svg/>')]);
    expect(WorkspaceBrand::mark(false))->not->toBe('data:image/png;base64,'.base64_encode('<svg/>'));
});
