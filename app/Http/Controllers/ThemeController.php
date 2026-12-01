<?php

namespace App\Http\Controllers;

use App\Support\Appearance;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Remembers the signed-in person's colour theme (light / dark / system), so
 * it follows them to every device. The browser applies it at once through
 * Flux; this only stores it in the user's preferences.
 */
class ThemeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $theme = $request->input('theme');
        abort_unless(is_string($theme) && in_array($theme, Appearance::THEMES, true), 422);

        $user = $request->user();
        $prefs = $user->notification_prefs ?? [];
        $prefs['theme'] = $theme;
        $user->forceFill(['notification_prefs' => $prefs])->save();

        return response()->noContent();
    }
}
