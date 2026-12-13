package com.attendance.attendance_app

import android.content.Context
import android.location.LocationManager
import android.os.Build
import android.os.SystemClock
import android.provider.Settings
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "attendance/clock").setMethodCallHandler { call, result ->
            if (call.method == "read") result.success(readClock()) else result.notImplemented()
        }
    }

    /**
     * Time the user cannot change: elapsed real time since power-on (deep sleep included) and the boot count.
     * Also the "Automatic date & time" setting and the satellite time of the last GPS fix, for the server's checks.
     */
    private fun readClock(): Map<String, Any?> {
        val values = mutableMapOf<String, Any?>(
            "elapsedMs" to SystemClock.elapsedRealtime(),
            "bootId" to bootCount(),
            "autoTimeEnabled" to try {
                Settings.Global.getInt(contentResolver, Settings.Global.AUTO_TIME, 0) == 1
            } catch (e: Exception) {
                null
            },
            "gpsFixUtcMs" to null,
            "gpsFixElapsedMs" to null,
        )
        try {
            // GPS provider only: its time comes from the satellites. Fused and network fixes may use the phone clock.
            val manager = getSystemService(Context.LOCATION_SERVICE) as LocationManager
            manager.getLastKnownLocation(LocationManager.GPS_PROVIDER)?.let { fix ->
                values["gpsFixUtcMs"] = fix.time
                values["gpsFixElapsedMs"] = fix.elapsedRealtimeNanos / 1_000_000
            }
        } catch (e: SecurityException) {
            // No location permission: no GPS time.
        }
        return values
    }

    private fun bootCount(): String? {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.N) return null
        return try {
            Settings.Global.getInt(contentResolver, Settings.Global.BOOT_COUNT).toString()
        } catch (e: Exception) {
            null
        }
    }
}
