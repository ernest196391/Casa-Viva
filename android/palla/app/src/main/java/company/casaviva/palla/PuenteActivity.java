package company.casaviva.palla;

import android.Manifest;
import android.app.Activity;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.PowerManager;
import android.provider.Settings;

/**
 * 2.0 (3-dic): el puente web → app cuando la web va en TWA (Chrome). La web navega a
 * intent://puente?token=…&active=1&available=1&until=…&sonido=1#Intent;scheme=pallaapp;package=…;end
 * y aquí se hace lo mismo que hacía window.PallaApp en el WebView (MainActivity.Bridge). Sin pantalla: hace y se cierra.
 */
public class PuenteActivity extends Activity {
    private static final int REQ = 7;
    private boolean enLinea; // chofer se pone En línea: que suene con pantalla apagada (batería, inicio automático en Xiaomi)

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        Uri d = getIntent() == null ? null : getIntent().getData();
        if (d == null || !"pallaapp".equals(d.getScheme())) { finish(); return; }
        boolean pedirPermisos = false;
        enLinea = false;
        String token = d.getQueryParameter("token");
        if (token != null && !token.trim().isEmpty() && token.length() < 400) {
            boolean changed = !token.equals(Prefs.token(this));
            Prefs.setToken(this, token);
            if (changed || !Prefs.ready(this)) { final android.content.Context c = getApplicationContext(); new Thread(() -> AvisosService.configure(c), "palla-config").start(); }
            pedirPermisos = true;
        }
        String active = d.getQueryParameter("active");
        if (active != null) {
            boolean a = "1".equals(active);
            if (a != Prefs.active(this)) { Prefs.setActive(this, a); AvisosService.track(this, a); }
            pedirPermisos |= a;
        }
        String avail = d.getQueryParameter("available");
        if (avail != null) {
            boolean on = "1".equals(avail);
            long until = 0;
            try { until = (long) Double.parseDouble(d.getQueryParameter("until") == null ? "0" : d.getQueryParameter("until")); } catch (NumberFormatException ignored) { }
            if (on != Prefs.available(this) || until != Prefs.availableUntil(this)) { Prefs.setAvailable(this, on, until); AvisosService.availability(this); }
            pedirPermisos |= on;
            enLinea = BuildConfig.CHOFER && on;
        }
        if ("1".equals(d.getQueryParameter("sonido"))) { AvisosService.startSiren(this); }
        if (pedirPermisos && permisos()) { return; } // espera la respuesta
        finish();
    }

    /** Avisos y ubicación (una vez); después, batería sin restricciones. true = se preguntó algo. */
    private boolean permisos() {
        if (Build.VERSION.SDK_INT < 23) { return false; }
        java.util.List<String> faltan = new java.util.ArrayList<>();
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) { faltan.add(Manifest.permission.POST_NOTIFICATIONS); }
        if (checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED) { faltan.add(Manifest.permission.ACCESS_FINE_LOCATION); faltan.add(Manifest.permission.ACCESS_COARSE_LOCATION); }
        if (!faltan.isEmpty()) { requestPermissions(faltan.toArray(new String[0]), REQ); return true; }
        return bateria();
    }

    private boolean bateria() {
        PowerManager pm = (PowerManager) getSystemService(POWER_SERVICE);
        boolean dormida = pm != null && !pm.isIgnoringBatteryOptimizations(getPackageName());
        if (dormida && (enLinea || !Prefs.batteryAsked(this))) {
            Prefs.setBatteryAsked(this);
            try { startActivity(new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:" + getPackageName()))); } catch (Exception ignored) { }
            return false;
        }
        String m = (Build.MANUFACTURER + " " + Build.BRAND).toLowerCase(java.util.Locale.ROOT);
        if (enLinea && (m.contains("xiaomi") || m.contains("redmi") || m.contains("poco")) && !Prefs.autostartAsked(this)) {
            Prefs.setAutostartAsked(this);
            Intent i = new Intent().setComponent(new android.content.ComponentName("com.miui.securitycenter", "com.miui.permcenter.autostart.AutoStartManagementActivity"));
            if (getPackageManager().resolveActivity(i, 0) == null) { i = new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:" + getPackageName())); }
            android.widget.Toast.makeText(this, "Busca «Pa'llá Chofer» y activa «Inicio automático»", android.widget.Toast.LENGTH_LONG).show();
            try { startActivity(i); } catch (Exception ignored) { }
        }
        return false;
    }

    @Override
    public void onRequestPermissionsResult(int code, String[] permissions, int[] results) {
        super.onRequestPermissionsResult(code, permissions, results);
        if (Prefs.active(this)) { AvisosService.track(this, true); }
        bateria();
        finish();
    }
}
