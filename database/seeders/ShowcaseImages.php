<?php

namespace Database\Seeders;

use App\Support\ProductPhotos;
use GdImage;
use RuntimeException;

/**
 * Original product illustrations for the showcase data, drawn with PHP's GD at seed time: brand-free geometric shapes on a
 * neutral backdrop, no text, no logos, no people, no third-party or generated images (see showcase/SOURCES.md). The output is
 * a JPEG that is then handed to the application's own photo pipeline ({@see ProductPhotos}), exactly like an upload.
 */
final class ShowcaseImages
{
    /** Logical canvas of the drawing code; it is drawn at twice the size and scaled down for smooth edges. */
    private const LOGICAL = 800;

    private const SUPER = 2;

    /** @var array<string, array{0: int, 1: int, 2: int}> */
    private const COLORS = [
        'white' => [246, 247, 249], 'paper' => [250, 250, 246], 'gray' => [150, 156, 166], 'dark' => [58, 63, 74], 'black' => [34, 37, 44],
        'silver' => [196, 201, 210], 'navy' => [38, 70, 130], 'blue' => [58, 118, 196], 'sky' => [140, 190, 232], 'teal' => [30, 142, 140],
        'green' => [70, 160, 96], 'lime' => [160, 200, 70], 'yellow' => [240, 200, 70], 'orange' => [236, 140, 56], 'red' => [208, 64, 64],
        'pink' => [226, 120, 160], 'purple' => [124, 92, 180], 'brown' => [176, 128, 82], 'wood' => [200, 154, 104],
    ];

    /** The shapes this class can draw. */
    public const SHAPES = [
        'ream', 'pen', 'marker', 'notebook', 'folder', 'box', 'bottle', 'jerrycan', 'bucket', 'laptop', 'monitor', 'keyboard', 'mouse',
        'printer', 'toner', 'ups', 'router', 'switch', 'ap', 'cable', 'chair', 'desk', 'cabinet', 'whiteboard', 'shelf', 'projector',
        'flash', 'hdd', 'tablet', 'roll',
    ];

    private GdImage $im;

    private int $scale;

    /** Writes the illustration to `$path` (JPEG) and returns the path. */
    public static function render(string $shape, string $color, string $path): string
    {
        if (! in_array($shape, self::SHAPES, true)) {
            throw new RuntimeException("Unknown illustration shape {$shape}.");
        }
        $painter = new self;
        $size = self::LOGICAL * self::SUPER;
        $painter->scale = self::SUPER;
        $painter->im = imagecreatetruecolor($size, $size);
        $painter->backdrop();
        $painter->{'draw'.ucfirst($shape)}($color);

        $out = imagecreatetruecolor(self::LOGICAL, self::LOGICAL);
        imagecopyresampled($out, $painter->im, 0, 0, 0, 0, self::LOGICAL, self::LOGICAL, $size, $size);
        imagejpeg($out, $path, 88);

        return $path;
    }

    // ---- primitives (logical coordinates, 0..800) ------------------------------------------------------------------------------

    private function c(string|array $color, float $shade = 1.0): int
    {
        [$r, $g, $b] = is_array($color) ? $color : (self::COLORS[$color] ?? self::COLORS['gray']);
        $f = fn (int $v) => (int) max(0, min(255, round($shade >= 1 ? $v + (255 - $v) * ($shade - 1) : $v * $shade)));

        return (int) imagecolorallocate($this->im, $f($r), $f($g), $f($b));
    }

    private function s(float $v): int
    {
        return (int) round($v * $this->scale);
    }

    /** @param  list<float|int>  $points  x1, y1, x2, y2 ... */
    private function poly(array $points, int $color): void
    {
        imagefilledpolygon($this->im, array_map(fn ($v) => $this->s($v), $points), $color);
    }

    private function rect(float $x, float $y, float $w, float $h, int $color): void
    {
        imagefilledrectangle($this->im, $this->s($x), $this->s($y), $this->s($x + $w) - 1, $this->s($y + $h) - 1, $color);
    }

    private function rrect(float $x, float $y, float $w, float $h, float $r, int $color): void
    {
        $r = min($r, $w / 2, $h / 2);
        $this->rect($x + $r, $y, $w - 2 * $r, $h, $color);
        $this->rect($x, $y + $r, $w, $h - 2 * $r, $color);
        foreach ([[$x + $r, $y + $r], [$x + $w - $r, $y + $r], [$x + $r, $y + $h - $r], [$x + $w - $r, $y + $h - $r]] as [$cx, $cy]) {
            $this->ellipse($cx, $cy, 2 * $r, 2 * $r, $color);
        }
    }

    private function ellipse(float $cx, float $cy, float $w, float $h, int $color): void
    {
        imagefilledellipse($this->im, $this->s($cx), $this->s($cy), $this->s($w), $this->s($h), $color);
    }

    /** A thick line as a polygon. */
    private function bar(float $x1, float $y1, float $x2, float $y2, float $width, int $color): void
    {
        $dx = $x2 - $x1;
        $dy = $y2 - $y1;
        $len = max(0.001, sqrt($dx * $dx + $dy * $dy));
        $nx = -$dy / $len * $width / 2;
        $ny = $dx / $len * $width / 2;
        $this->poly([$x1 + $nx, $y1 + $ny, $x2 + $nx, $y2 + $ny, $x2 - $nx, $y2 - $ny, $x1 - $nx, $y1 - $ny], $color);
        $this->ellipse($x1, $y1, $width, $width, $color);
        $this->ellipse($x2, $y2, $width, $width, $color);
    }

    /** Neutral studio backdrop: a soft vertical gradient with a floor shade. */
    private function backdrop(): void
    {
        $size = self::LOGICAL * self::SUPER;
        for ($y = 0; $y < $size; $y++) {
            $t = $y / $size;
            $v = (int) round(244 - 24 * $t);
            $line = imagecolorallocate($this->im, $v, $v + 1, $v + 4);
            imageline($this->im, 0, $y, $size, $y, $line);
        }
        $this->ellipse(400, 660, 520, 70, $this->c([206, 210, 217]));
    }

    private function shadow(float $cx, float $cy, float $w): void
    {
        $this->ellipse($cx, $cy, $w, $w * 0.14, $this->c([196, 200, 208]));
    }

    // ---- shapes ----------------------------------------------------------------------------------------------------------------

    private function drawReam(string $band): void
    {
        $this->shadow(400, 640, 460);
        $this->poly([170, 330, 500, 330, 640, 270, 310, 270], $this->c('white'));            // top
        $this->poly([500, 330, 640, 270, 640, 560, 500, 620], $this->c('silver'));           // side
        $this->rect(170, 330, 330, 290, $this->c('paper'));                                   // front
        $this->rect(170, 440, 330, 80, $this->c($band));                                       // wrapper band
        $this->poly([500, 440, 640, 395, 640, 455, 500, 520], $this->c($band, 0.78));
        foreach ([350, 365, 380, 395] as $y) {
            imageline($this->im, $this->s(170), $this->s($y), $this->s(500), $this->s($y), $this->c('silver'));
        }
    }

    private function drawPen(string $color): void
    {
        $this->shadow(400, 600, 520);
        $this->bar(190, 560, 560, 230, 46, $this->c($color));
        $this->bar(190, 560, 330, 435, 50, $this->c('dark'));
        $this->poly([560, 230, 640, 150, 668, 178, 596, 262], $this->c('silver'));
        $this->poly([640, 150, 690, 100, 700, 110, 668, 178], $this->c('dark'));
        $this->bar(380, 395, 520, 270, 14, $this->c($color, 1.35));
        $this->bar(210, 480, 250, 520, 8, $this->c('silver'));
    }

    private function drawMarker(string $color): void
    {
        $this->shadow(400, 600, 520);
        $this->bar(200, 540, 520, 260, 70, $this->c('white'));
        $this->bar(200, 540, 320, 435, 76, $this->c($color));
        $this->bar(500, 280, 600, 192, 52, $this->c($color, 0.75));
        $this->bar(600, 192, 650, 148, 30, $this->c('dark'));
        $this->bar(330, 450, 470, 328, 18, $this->c($color, 1.3));
    }

    private function drawNotebook(string $color): void
    {
        $this->shadow(400, 650, 400);
        $this->poly([250, 190, 560, 150, 585, 600, 275, 640], $this->c($color, 0.7));         // shadowed back edge
        $this->poly([232, 170, 548, 130, 572, 580, 256, 620], $this->c($color));
        $this->poly([300, 260, 520, 232, 526, 280, 306, 308], $this->c('white'));              // label
        $this->poly([306, 336, 524, 308, 527, 330, 309, 358], $this->c('silver'));
        $this->poly([310, 376, 528, 348, 531, 370, 313, 398], $this->c('silver'));
        for ($i = 0; $i < 8; $i++) {                                                           // spiral rings
            $y = 190 + $i * 54;
            $this->ellipse(244 + $i * 3.2, $y, 30, 30, $this->c('silver'));
            $this->ellipse(244 + $i * 3.2, $y, 14, 14, $this->c([226, 229, 235]));
        }
    }

    private function drawFolder(string $color): void
    {
        $this->shadow(400, 640, 480);
        $this->poly([180, 250, 320, 250, 350, 215, 470, 215, 500, 250, 640, 250, 640, 330, 180, 330], $this->c($color, 0.78));
        $this->rrect(180, 290, 460, 330, 14, $this->c($color));
        $this->rect(180, 290, 460, 12, $this->c($color, 1.25));
        $this->rrect(300, 360, 220, 56, 10, $this->c('white'));
    }

    private function drawBox(string $color): void
    {
        $this->shadow(400, 650, 480);
        $this->poly([190, 330, 400, 270, 620, 330, 400, 400], $this->c($color, 1.18));         // top
        $this->poly([190, 330, 400, 400, 400, 640, 190, 570], $this->c($color));               // left
        $this->poly([400, 400, 620, 330, 620, 560, 400, 640], $this->c($color, 0.78));         // right
        $this->poly([390, 280, 410, 280, 410, 400, 390, 400], $this->c('paper'));              // tape on top
        $this->poly([296, 300, 340, 312, 340, 442, 296, 426], $this->c('paper'));
        $this->poly([232, 470, 360, 512, 360, 560, 232, 518], $this->c('white'));              // label
    }

    private function drawBottle(string $color): void
    {
        $this->shadow(400, 645, 340);
        $this->rrect(280, 300, 240, 340, 40, $this->c($color));
        $this->rrect(280, 300, 240, 340, 40, $this->c($color));
        $this->rrect(300, 380, 200, 160, 10, $this->c('white'));
        $this->rect(300, 410, 200, 26, $this->c($color, 1.25));
        $this->rrect(350, 220, 100, 100, 18, $this->c($color, 0.85));
        $this->rrect(335, 170, 130, 64, 12, $this->c('dark'));
        $this->poly([440, 175, 540, 168, 548, 200, 440, 214], $this->c('dark'));
        $this->rect(295, 320, 14, 200, $this->c($color, 1.3));
    }

    private function drawJerrycan(string $color): void
    {
        $this->shadow(400, 650, 420);
        $this->rrect(210, 230, 380, 400, 36, $this->c($color));
        $this->poly([210, 266, 450, 230, 450, 290, 210, 320], $this->c($color, 0.82));
        $this->rrect(250, 270, 140, 60, 26, $this->c('paper'));                                   // handle opening
        $this->rrect(450, 190, 90, 60, 10, $this->c('dark'));                                      // cap
        $this->rrect(268, 420, 264, 150, 12, $this->c('white'));
        $this->rect(268, 454, 264, 24, $this->c($color, 1.25));
        $this->rect(268, 500, 190, 12, $this->c('silver'));
    }

    private function drawBucket(string $color): void
    {
        $this->shadow(400, 650, 420);
        $this->poly([250, 330, 550, 330, 510, 620, 290, 620], $this->c($color));
        $this->ellipse(400, 330, 300, 62, $this->c($color, 1.25));
        $this->ellipse(400, 332, 262, 46, $this->c($color, 0.55));
        $this->rrect(300, 440, 200, 90, 14, $this->c('white'));
        for ($i = -1; $i <= 1; $i++) {
            $this->rect(396 + $i * 50, 570, 8, 40, $this->c($color, 0.8));
        }
        imagesetthickness($this->im, $this->s(12));
        imagearc($this->im, $this->s(400), $this->s(330), $this->s(330), $this->s(260), 180, 360, $this->c('gray'));
        imagesetthickness($this->im, 1);
    }

    private function drawLaptop(string $color): void
    {
        $this->shadow(400, 600, 560);
        $this->rrect(210, 190, 380, 270, 18, $this->c($color, 0.62));
        $this->rrect(228, 208, 344, 234, 8, $this->c([36, 48, 70]));
        $this->poly([228, 208, 420, 208, 330, 442, 228, 442], $this->c([52, 70, 104]));
        $this->poly([150, 470, 650, 470, 700, 560, 100, 560], $this->c($color));
        $this->rrect(100, 556, 600, 22, 10, $this->c($color, 0.7));
        $this->rrect(330, 500, 140, 38, 10, $this->c($color, 0.78));
        $this->rect(250, 478, 300, 6, $this->c($color, 0.82));
    }

    private function drawMonitor(string $color): void
    {
        $this->shadow(400, 640, 420);
        $this->rrect(130, 170, 540, 340, 20, $this->c($color, 0.5));
        $this->rrect(150, 190, 500, 290, 8, $this->c([32, 52, 90]));
        $this->poly([150, 190, 420, 190, 300, 480, 150, 480], $this->c([54, 84, 138]));
        $this->rect(375, 510, 50, 90, $this->c($color, 0.62));
        $this->rrect(290, 590, 220, 34, 16, $this->c($color, 0.5));
        $this->ellipse(400, 495, 12, 12, $this->c('green'));
    }

    private function drawKeyboard(string $color): void
    {
        $this->shadow(400, 600, 580);
        $this->poly([110, 400, 690, 400, 740, 560, 60, 560], $this->c($color, 0.72));
        for ($row = 0; $row < 4; $row++) {
            for ($col = 0; $col < 12; $col++) {
                $y = 420 + $row * 34;
                $x0 = 108 + $col * 47 - $row * 12 + 20;
                $this->rrect($x0, $y, 40, 26, 5, $this->c($color, 1.2));
            }
        }
        $this->rrect(260, 556 - 28, 280, 24, 6, $this->c($color, 1.2));
    }

    private function drawMouse(string $color): void
    {
        $this->shadow(400, 640, 300);
        $this->ellipse(400, 420, 280, 400, $this->c($color, 0.82));
        $this->ellipse(400, 410, 266, 384, $this->c($color));
        $this->rect(398, 230, 4, 150, $this->c($color, 0.5));
        $this->rrect(386, 270, 28, 70, 12, $this->c('dark'));
        imageline($this->im, $this->s(268), $this->s(380), $this->s(532), $this->s(380), $this->c($color, 0.5));
        $this->ellipse(330, 300, 70, 100, $this->c($color, 1.2));
    }

    private function drawPrinter(string $color): void
    {
        $this->shadow(400, 640, 560);
        $this->poly([250, 250, 550, 250, 580, 330, 220, 330], $this->c('white'));              // paper in the tray
        $this->rrect(120, 320, 560, 250, 28, $this->c($color));
        $this->rrect(120, 320, 560, 90, 28, $this->c($color, 1.22));
        $this->rrect(190, 470, 420, 70, 8, $this->c($color, 0.5));
        $this->poly([230, 536, 570, 536, 590, 640, 210, 640], $this->c('white'));              // printed sheet
        $this->rrect(540, 350, 100, 28, 6, $this->c('dark'));
        $this->ellipse(566, 364, 10, 10, $this->c('green'));
    }

    private function drawToner(string $color): void
    {
        $this->shadow(400, 640, 540);
        $this->rrect(130, 340, 540, 240, 30, $this->c($color));
        $this->rect(130, 400, 540, 14, $this->c($color, 0.7));
        $this->rrect(130, 340, 540, 60, 30, $this->c($color, 1.2));
        $this->rrect(180, 300, 200, 60, 16, $this->c('dark'));                                 // handle
        $this->rrect(240, 470, 320, 70, 8, $this->c('white'));
        $this->rect(256, 492, 230, 12, $this->c('silver'));
        $this->rect(256, 512, 150, 12, $this->c('silver'));
        $this->rrect(630, 400, 60, 110, 10, $this->c('gray'));
    }

    private function drawUps(string $color): void
    {
        $this->shadow(400, 650, 460);
        $this->poly([190, 320, 610, 320, 640, 270, 220, 270], $this->c($color, 1.25));
        $this->rrect(190, 310, 420, 320, 22, $this->c($color));
        $this->rrect(230, 360, 150, 60, 10, $this->c('dark'));
        foreach ([0, 1, 2] as $i) {
            $this->ellipse(430 + $i * 50, 392, 22, 22, $this->c($i === 0 ? 'green' : ($i === 1 ? 'yellow' : 'gray')));
        }
        foreach ([0, 1, 2] as $i) {
            $this->rrect(240 + $i * 120, 500, 90, 66, 10, $this->c('black'));
            $this->rect(262 + $i * 120, 520, 10, 26, $this->c('gray'));
            $this->rect(298 + $i * 120, 520, 10, 26, $this->c('gray'));
        }
    }

    private function drawRouter(string $color): void
    {
        $this->shadow(400, 640, 500);
        $this->bar(250, 440, 190, 190, 22, $this->c('dark'));
        $this->bar(400, 440, 400, 150, 22, $this->c('dark'));
        $this->bar(550, 440, 610, 190, 22, $this->c('dark'));
        $this->poly([160, 440, 640, 440, 700, 600, 100, 600], $this->c($color));
        $this->poly([160, 440, 640, 440, 650, 470, 150, 470], $this->c($color, 1.25));
        foreach ([0, 1, 2, 3, 4] as $i) {
            $this->ellipse(220 + $i * 90, 540, 22, 22, $this->c($i < 3 ? 'green' : 'sky'));
        }
    }

    private function drawSwitch(string $color): void
    {
        $this->shadow(400, 600, 640);
        $this->rrect(70, 360, 660, 190, 16, $this->c($color));
        $this->rect(70, 360, 660, 28, $this->c($color, 1.2));
        for ($i = 0; $i < 8; $i++) {
            $this->rrect(120 + $i * 72, 430, 52, 50, 6, $this->c('black'));
            $this->rect(130 + $i * 72, 440, 32, 14, $this->c('gray'));
            $this->ellipse(146 + $i * 72, 500, 10, 10, $this->c($i % 3 === 0 ? 'yellow' : 'green'));
        }
        $this->ellipse(100, 460, 16, 16, $this->c('green'));
    }

    private function drawAp(string $color): void
    {
        $this->shadow(400, 600, 460);
        $this->ellipse(400, 440, 420, 190, $this->c($color, 0.75));
        $this->ellipse(400, 410, 420, 190, $this->c($color));
        $this->ellipse(400, 396, 320, 120, $this->c($color, 1.18));
        $this->ellipse(400, 396, 180, 70, $this->c($color, 0.9));
        $this->ellipse(400, 396, 22, 22, $this->c('sky'));
        $this->rect(386, 220, 28, 90, $this->c('gray'));
        $this->rrect(340, 180, 120, 56, 12, $this->c('silver'));
    }

    private function drawCable(string $color): void
    {
        $this->shadow(400, 650, 480);
        $this->poly([150, 300, 650, 300, 650, 600, 150, 600], $this->c('wood'));
        $this->poly([150, 300, 200, 250, 700, 250, 650, 300], $this->c('wood', 1.2));
        $this->poly([650, 300, 700, 250, 700, 550, 650, 600], $this->c('wood', 0.8));
        $this->ellipse(400, 450, 400, 400, $this->c($color, 0.7));
        $this->ellipse(400, 450, 340, 340, $this->c($color));
        $this->ellipse(400, 450, 260, 260, $this->c($color, 1.2));
        $this->ellipse(400, 450, 190, 190, $this->c($color, 0.82));
        $this->ellipse(400, 450, 90, 90, $this->c('paper'));
        $this->bar(560, 560, 690, 600, 20, $this->c($color));
    }

    private function drawChair(string $color): void
    {
        $this->shadow(400, 660, 420);
        $this->rrect(250, 130, 300, 280, 40, $this->c($color));                                // backrest
        $this->rrect(270, 150, 260, 240, 30, $this->c($color, 1.15));
        $this->rrect(230, 420, 340, 70, 28, $this->c($color, 0.82));                          // seat
        $this->rect(386, 490, 28, 100, $this->c('gray'));                                      // column
        foreach ([[400, 600, 210, 650], [400, 600, 590, 650], [400, 600, 320, 660], [400, 600, 480, 660]] as [$x1, $y1, $x2, $y2]) {
            $this->bar($x1, $y1, $x2, $y2, 18, $this->c('dark'));
            $this->ellipse($x2, $y2 + 6, 34, 34, $this->c('black'));
        }
        $this->bar(215, 440, 215, 380, 18, $this->c('dark'));
        $this->bar(585, 440, 585, 380, 18, $this->c('dark'));
    }

    private function drawDesk(string $color): void
    {
        $this->shadow(400, 660, 560);
        $this->poly([110, 330, 560, 330, 700, 270, 250, 270], $this->c($color, 1.2));          // top face
        $this->rect(110, 330, 450, 30, $this->c($color));
        $this->poly([560, 330, 700, 270, 700, 300, 560, 360], $this->c($color, 0.78));
        $this->rect(130, 360, 24, 290, $this->c('gray'));                                      // legs
        $this->rect(500, 360, 24, 290, $this->c('gray'));
        $this->rrect(330, 360, 170, 190, 8, $this->c($color, 0.88));                           // drawers
        $this->rect(350, 380, 130, 70, $this->c($color, 1.08));
        $this->rect(350, 460, 130, 70, $this->c($color, 1.08));
        $this->rect(402, 408, 26, 8, $this->c('dark'));
        $this->rect(402, 488, 26, 8, $this->c('dark'));
    }

    private function drawCabinet(string $color): void
    {
        $this->shadow(400, 660, 420);
        $this->rrect(250, 150, 300, 500, 14, $this->c($color));
        $this->rect(250, 150, 300, 16, $this->c($color, 1.25));
        for ($i = 0; $i < 4; $i++) {
            $y = 180 + $i * 114;
            $this->rrect(270, $y, 260, 100, 8, $this->c($color, 1.12));
            $this->rrect(350, $y + 24, 100, 20, 8, $this->c('dark'));
            $this->rect(300, $y + 62, 70, 20, $this->c('white'));
        }
    }

    private function drawWhiteboard(string $color): void
    {
        $this->shadow(400, 640, 540);
        $this->rrect(120, 170, 560, 380, 14, $this->c('silver'));
        $this->rect(140, 190, 520, 340, $this->c('white'));
        $this->poly([140, 190, 330, 190, 140, 330], $this->c([238, 241, 246]));
        $this->rect(180, 260, 200, 10, $this->c($color));
        $this->rect(180, 300, 300, 10, $this->c($color, 1.3));
        $this->rect(180, 340, 250, 10, $this->c($color));
        $this->rect(120, 550, 560, 24, $this->c('gray'));
        $this->rrect(540, 534, 90, 22, 8, $this->c($color));
        $this->rect(250, 574, 24, 70, $this->c('dark'));
        $this->rect(526, 574, 24, 70, $this->c('dark'));
    }

    private function drawShelf(string $color): void
    {
        $this->shadow(400, 660, 440);
        $this->rect(220, 130, 360, 520, $this->c($color, 0.85));
        $palette = ['red', 'blue', 'green', 'yellow', 'purple', 'orange', 'teal'];
        for ($shelf = 0; $shelf < 5; $shelf++) {
            $y = 150 + $shelf * 100;
            $this->rect(236, $y, 328, 88, $this->c($color, 0.6));
            $x = 244;
            for ($b = 0; $b < 7 && $x < 540; $b++) {
                $w = 26 + (($shelf * 7 + $b * 5) % 4) * 6;
                $h = 56 + (($shelf * 3 + $b * 7) % 4) * 8;
                $this->rect($x, $y + 88 - $h, $w, $h, $this->c($palette[($shelf + $b) % 7], 1.0));
                $x += $w + 4;
            }
            $this->rect(220, $y + 88, 360, 12, $this->c($color));
        }
    }

    private function drawProjector(string $color): void
    {
        $this->shadow(400, 600, 520);
        $this->poly([150, 380, 650, 380, 690, 330, 190, 330], $this->c($color, 1.2));
        $this->rrect(150, 370, 500, 190, 26, $this->c($color));
        $this->ellipse(500, 465, 160, 160, $this->c('dark'));
        $this->ellipse(500, 465, 120, 120, $this->c('black'));
        $this->ellipse(500, 465, 64, 64, $this->c([60, 92, 150]));
        $this->ellipse(480, 445, 20, 20, $this->c('sky'));
        for ($i = 0; $i < 5; $i++) {
            $this->rect(200 + $i * 26, 410, 14, 90, $this->c($color, 0.7));
        }
        $this->ellipse(330, 520, 18, 18, $this->c('green'));
    }

    private function drawFlash(string $color): void
    {
        $this->shadow(400, 600, 520);
        $this->poly([180, 360, 520, 300, 560, 520, 220, 580], $this->c($color));
        $this->poly([180, 360, 520, 300, 524, 322, 184, 382], $this->c($color, 1.3));
        $this->poly([520, 300, 690, 270, 722, 450, 552, 482], $this->c('silver'));
        $this->poly([548, 330, 650, 312, 660, 372, 558, 390], $this->c('dark'));
        $this->ellipse(268, 460, 56, 56, $this->c('white'));
        $this->ellipse(268, 460, 30, 30, $this->c($color, 0.7));
    }

    private function drawHdd(string $color): void
    {
        $this->shadow(400, 620, 480);
        $this->rrect(180, 220, 420, 360, 34, $this->c($color));
        $this->rrect(200, 240, 380, 320, 24, $this->c($color, 1.15));
        $this->rect(200, 440, 380, 8, $this->c($color, 0.7));
        $this->ellipse(270, 500, 26, 26, $this->c('green'));
        $this->rrect(420, 480, 120, 36, 10, $this->c($color, 0.7));
        $this->bar(560, 560, 690, 600, 18, $this->c('dark'));
        $this->rrect(600, 215, 40, 20, 8, $this->c('dark'));
    }

    private function drawTablet(string $color): void
    {
        $this->shadow(400, 650, 420);
        $this->rrect(190, 160, 420, 490, 40, $this->c($color, 0.7));
        $this->rrect(214, 190, 372, 430, 14, $this->c([32, 52, 90]));
        $this->poly([214, 190, 440, 190, 214, 480], $this->c([54, 84, 138]));
        $this->ellipse(400, 175, 12, 12, $this->c('black'));
        $this->rrect(300, 630, 200, 10, 5, $this->c($color, 0.9));
    }

    private function drawRoll(string $color): void
    {
        $this->shadow(400, 630, 420);
        $this->rect(220, 330, 360, 200, $this->c($color));
        $this->ellipse(400, 530, 360, 90, $this->c($color, 0.75));
        $this->ellipse(400, 330, 360, 90, $this->c($color, 1.25));
        $this->ellipse(400, 330, 130, 34, $this->c('paper'));
        $this->ellipse(400, 330, 90, 22, $this->c([210, 214, 220]));
        $this->rect(240, 430, 320, 40, $this->c('white'));
        $this->ellipse(400, 470, 320, 18, $this->c('white'));
    }
}
