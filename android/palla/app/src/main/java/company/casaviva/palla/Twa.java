package company.casaviva.palla;

import android.app.Activity;
import android.content.Context;
import android.net.Uri;

import androidx.browser.trusted.TrustedWebActivityIntentBuilder;

import com.google.androidbrowserhelper.trusted.TwaLauncher;
import com.google.androidbrowserhelper.trusted.TwaProviderPicker;

/**
 * 2.0 (3-dic): la web de Pa'llá en Chrome a pantalla completa (Trusted Web Activity), con la MISMA sesión que Chrome.
 * La app sigue haciendo lo nativo (avisos por ntfy con bocina, recorrido en segundo plano, batería); la web le habla
 * por PuenteActivity (intent pallaapp://puente?…) porque en una TWA no hay window.PallaApp nativo.
 */
final class Twa {
    private Twa() { }

    /** ¿Hay un navegador (Chrome) que abra TWA? Si no, la app sigue con su WebView. */
    static boolean disponible(Context c) {
        try {
            return TwaProviderPicker.pickProvider(c.getPackageManager()).launchMode == TwaProviderPicker.LaunchMode.TRUSTED_WEB_ACTIVITY;
        } catch (Throwable t) { return false; }
    }

    /** La dirección con ?twa=<paquete> (la web enciende su puente) sin perder el #… */
    static Uri url(Context c, String url) {
        Uri u = Uri.parse(url);
        return u.buildUpon().appendQueryParameter("twa", c.getPackageName()).build();
    }

    static TwaLauncher abrir(Activity a, String url, Runnable hecho) {
        TwaLauncher l = new TwaLauncher(a);
        TrustedWebActivityIntentBuilder b = new TrustedWebActivityIntentBuilder(url(a, url))
            .setDefaultColorSchemeParams(new androidx.browser.customtabs.CustomTabColorSchemeParams.Builder()
                .setToolbarColor(0xFF121212).setNavigationBarColor(0xFFFFFFFF).build());
        l.launch(b, null, null, hecho);
        return l;
    }
}
