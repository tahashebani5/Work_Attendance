import 'package:flutter/foundation.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';

/// App settings. The server address comes from `frontend/.env` (copy `.env.example`):
///   API_URL=http://192.168.1.10:8000/api/v1
/// A `--dart-define=API_URL=...` on the command line wins over the file.
/// The value is read at build time and packed into the app: rebuild after changing it.
class AppConfig {
  static const _fromCommandLine = String.fromEnvironment('API_URL');
  static const _fallback = 'https://workattendance-production.up.railway.app/api/v1';

  /// Loads `.env` (bundled as an asset). A missing file is fine: the fallback is used.
  static Future<void> load() async {
    await dotenv.load(fileName: '.env', isOptional: true);
    debugPrint('API address: $apiUrl (from $apiUrlSource)');
  }

  static String? get _fromFile => dotenv.isInitialized ? dotenv.maybeGet('API_URL')?.trim() : null;

  /// Where [apiUrl] came from: --dart-define, .env, or the built-in fallback.
  static String get apiUrlSource => _fromCommandLine.trim().isNotEmpty
      ? '--dart-define API_URL, which overrides .env'
      : ((_fromFile ?? '').isNotEmpty ? '.env' : 'built-in fallback: no API_URL in .env');

  /// 10.0.2.2 is "this computer" when running on the Android emulator.
  static String get apiUrl {
    final url = [_fromCommandLine, _fromFile ?? '', _fallback].firstWhere((v) => v.trim().isNotEmpty).trim();
    return url.endsWith('/') ? url.substring(0, url.length - 1) : url;
  }

  static const appVersion = '1.0.0';
}
