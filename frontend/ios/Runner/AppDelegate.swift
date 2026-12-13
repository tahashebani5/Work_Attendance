import Flutter
import UIKit

@main
@objc class AppDelegate: FlutterAppDelegate, FlutterImplicitEngineDelegate {
  override func application(
    _ application: UIApplication,
    didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
  ) -> Bool {
    return super.application(application, didFinishLaunchingWithOptions: launchOptions)
  }

  func didInitializeImplicitFlutterEngine(_ engineBridge: FlutterImplicitEngineBridge) {
    GeneratedPluginRegistrant.register(with: engineBridge.pluginRegistry)

    guard let registrar = engineBridge.pluginRegistry.registrar(forPlugin: "TrustedClock") else { return }
    let channel = FlutterMethodChannel(name: "attendance/clock", binaryMessenger: registrar.messenger())
    channel.setMethodCallHandler { call, result in
      guard call.method == "read" else {
        result(FlutterMethodNotImplemented)
        return
      }
      // iOS can't read "Automatic date & time", and CLLocation.timestamp follows the phone clock: those stay null.
      result([
        "elapsedMs": AppDelegate.elapsedMs(),
        "bootId": AppDelegate.bootSessionId() as Any,
        "autoTimeEnabled": NSNull(),
        "gpsFixUtcMs": NSNull(),
        "gpsFixElapsedMs": NSNull(),
      ])
    }
  }

  /// Milliseconds since power-on, sleep included. Changing the date and time does not affect it.
  private static func elapsedMs() -> Int64 {
    var info = mach_timebase_info_data_t()
    mach_timebase_info(&info)
    let nanos = mach_continuous_time() * UInt64(info.numer) / UInt64(info.denom)
    return Int64(nanos / 1_000_000)
  }

  /// A new value after every reboot; nil when the system doesn't give it (the server then treats a reboot as unverified).
  private static func bootSessionId() -> String? {
    var size = 0
    guard sysctlbyname("kern.bootsessionuuid", nil, &size, nil, 0) == 0, size > 0 else { return nil }
    var buffer = [CChar](repeating: 0, count: size)
    guard sysctlbyname("kern.bootsessionuuid", &buffer, &size, nil, 0) == 0 else { return nil }
    return String(cString: buffer)
  }
}
