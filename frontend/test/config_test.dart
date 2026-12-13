import 'package:attendance_app/config.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('server address comes from .env, without a trailing slash', () {
    dotenv.loadFromString(envString: 'API_URL=http://10.0.2.2:8000/api/v1/');
    expect(AppConfig.apiUrl, 'http://10.0.2.2:8000/api/v1');
  });

  test('empty or missing value falls back to the production server', () {
    dotenv.loadFromString(envString: 'API_URL=', isOptional: true);
    expect(AppConfig.apiUrl, startsWith('https://'));
  });

  test('the bundled .env file is read', () async {
    TestWidgetsFlutterBinding.ensureInitialized();
    await AppConfig.load();
    expect(dotenv.maybeGet('API_URL'), isNotNull);
  });
}
