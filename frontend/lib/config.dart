/// App settings. Change the server address without editing code:
///   flutter run --dart-define=API_URL=http://192.168.1.10:8000/api/v1
class AppConfig {
  /// 10.0.2.2 is "this computer" when running on the Android emulator.
  static const apiUrl = String.fromEnvironment(
    'API_URL',
    defaultValue: 'http://10.0.2.2:8000/api/v1',
  );

  static const appVersion = '1.0.0';
}
