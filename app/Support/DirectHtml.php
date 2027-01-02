<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;

/**
 * Bind the V3 shell to the authenticated session. Keep JSON escaped even inside script data.
 */
final class DirectHtml
{
    public static function assets(string $html): string
    {
        return preg_replace_callback('~(src|href)="([a-z0-9./-]+\.(?:css|js))"~i', static function (array $m): string {
            $name = 'jogja/'.$m[2];
            $f = public_path($name);

            return $m[1].'="/'.$name.'?v='.(is_file($f) ? substr(hash_file('sha256', $f), 0, 12) : 'missing').'"';
        }, $html);
    }

    public static function render(array $page): string
    {
        $request = request();
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->is_active && ! $actor->must_change_password
            && (! $actor->isOwner() || $actor->hasConfirmedTwoFactor()), 403);

        $html = file_get_contents(resource_path('jogja/index.html'));
        $bootstrap = [
            'csrf' => csrf_token(),
            'actor' => DirectData::actor($actor),
            'page' => $page['component'],
            'version' => $page['version'] ?? '',
            'props' => $page['props'],
            'flash' => $page['flash'] ?? [],
            'state' => (new DirectData($actor))->read(),
        ];
        $payload = json_encode($bootstrap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $white = e(WorkspaceBrand::mark() ?? '/favicon.svg');
        $color = e(WorkspaceBrand::mark(false) ?? '/favicon.svg');
        $html = str_replace('__JOGJA_FAVICON__', $color, $html);
        $html = self::assets($html);
        $pdf = '';
        $manifest = public_path('build/manifest.json');
        if (is_file($manifest) && isset(json_decode(file_get_contents($manifest), true)['resources/js/direct.ts'])) {
            $pdf = '<script type="module" src="'.e(Vite::asset('resources/js/direct.ts')).'"></script>';
        }

        return Str::replaceFirst('</head>', $pdf.'<meta name="latansa-mark" content="'.$white.'"><meta name="latansa-mark-color" content="'.$color.'"><script type="application/json" id="jogja-state">'.$payload.'</script><script src="/jogja/state.js?v='.substr(hash_file('sha256', public_path('jogja/state.js')), 0, 12).'"></script></head>', $html);
    }
}
