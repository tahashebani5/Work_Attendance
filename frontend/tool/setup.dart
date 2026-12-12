// Run once after `flutter create`:   dart run tool/setup.dart
// Adds the permissions and build settings the attendance app needs
// (location, background location service, camera, notifications).
import 'dart:io';

void main() {
  _androidManifest();
  _androidGradle();
  _iosInfoPlist();
  stdout.writeln('\nDone. Now run: flutter pub get');
}

void _androidManifest() {
  final file = File('android/app/src/main/AndroidManifest.xml');
  if (!file.existsSync()) return _skip(file.path);
  var xml = file.readAsStringSync();

  const permissions = [
    'android.permission.INTERNET',
    'android.permission.ACCESS_FINE_LOCATION',
    'android.permission.ACCESS_COARSE_LOCATION',
    'android.permission.FOREGROUND_SERVICE',
    'android.permission.FOREGROUND_SERVICE_LOCATION',
    'android.permission.POST_NOTIFICATIONS',
    'android.permission.CAMERA',
    'android.permission.WAKE_LOCK',
  ];

  final missing = permissions.where((p) => !xml.contains('"$p"')).toList();
  if (missing.isNotEmpty) {
    final lines = missing.map((p) => '    <uses-permission android:name="$p" />').join('\n');
    xml = xml.replaceFirst('<application', '$lines\n\n    <application');
  }

  // Allows http:// during development (e.g. http://192.168.1.10:8000). Use https in production.
  if (!xml.contains('usesCleartextTraffic')) {
    xml = xml.replaceFirst('<application', '<application\n        android:usesCleartextTraffic="true"');
  }

  file.writeAsStringSync(xml);
  _ok(file.path);
}

void _androidGradle() {
  final kts = File('android/app/build.gradle.kts');
  final groovy = File('android/app/build.gradle');
  final file = kts.existsSync() ? kts : groovy;
  if (!file.existsSync()) return _skip('android/app/build.gradle(.kts)');
  final isKts = file == kts;
  var text = file.readAsStringSync();

  // ML Kit, camera and Firebase need Android 6.0+.
  text = text.replaceAll(RegExp(r'minSdk\s*=\s*flutter\.minSdkVersion'), 'minSdk = 23');
  text = text.replaceAll(RegExp(r'minSdkVersion\s+flutter\.minSdkVersion'), 'minSdkVersion 23');

  // flutter_local_notifications needs Java 8+ library desugaring.
  if (!text.contains('oreLibraryDesugaringEnabled')) {
    text = text.replaceFirst(
      RegExp(r'compileOptions\s*\{'),
      isKts ? 'compileOptions {\n        isCoreLibraryDesugaringEnabled = true' : 'compileOptions {\n        coreLibraryDesugaringEnabled true',
    );
  }
  if (!text.contains('desugar_jdk_libs')) {
    text += isKts
        ? '\ndependencies {\n    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")\n}\n'
        : "\ndependencies {\n    coreLibraryDesugaring 'com.android.tools:desugar_jdk_libs:2.1.4'\n}\n";
  }

  file.writeAsStringSync(text);
  _ok(file.path);
}

void _iosInfoPlist() {
  final file = File('ios/Runner/Info.plist');
  if (!file.existsSync()) return _skip(file.path);
  var plist = file.readAsStringSync();
  if (plist.contains('NSLocationWhenInUseUsageDescription')) return _ok(file.path);

  const additions = '''
	<key>NSLocationWhenInUseUsageDescription</key>
	<string>Your location is used to register attendance only inside the work area.</string>
	<key>NSLocationAlwaysAndWhenInUseUsageDescription</key>
	<string>During your work time the app checks that you are inside the work area, even in the background.</string>
	<key>NSCameraUsageDescription</key>
	<string>The camera is used to take attendance selfies.</string>
	<key>UIBackgroundModes</key>
	<array>
		<string>location</string>
		<string>fetch</string>
		<string>remote-notification</string>
	</array>
''';

  final end = plist.lastIndexOf('</dict>');
  plist = plist.substring(0, end) + additions + plist.substring(end);
  file.writeAsStringSync(plist);
  _ok(file.path);
}

void _ok(String path) => stdout.writeln('✓ $path');
void _skip(String path) => stdout.writeln('- skipped $path (not found)');
