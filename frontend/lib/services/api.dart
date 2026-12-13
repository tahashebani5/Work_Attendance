import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:pretty_dio_logger/pretty_dio_logger.dart';

import '../config.dart';
import '../i18n.dart';
import 'device_identity.dart';

class ApiException implements Exception {
  ApiException(this.message, {this.code, this.status});

  final String message;
  final String? code;
  final int? status;

  /// No answer from the server (no internet, server down).
  bool get isNetworkProblem => status == null;

  bool get isAuthProblem => status == 401 || code == 'device_not_approved' || code == 'account_disabled';

  @override
  String toString() => message;
}

/// Talks to the Laravel API. Adds the login token and the device id to every request.
class Api {
  Api._();

  static final Api instance = Api._();

  static const _storage = FlutterSecureStorage();

  final Dio _dio = Dio(BaseOptions(
    baseUrl: AppConfig.apiUrl,
    connectTimeout: const Duration(seconds: 15),
    receiveTimeout: const Duration(seconds: 30),
    sendTimeout: const Duration(seconds: 60),
    headers: {'Accept': 'application/json'},
  ));

  String? _token;
  bool _ready = false;

  static const _secretPaths = ['/auth/login', '/me/password'];

  bool get hasToken => _token != null;

  Future<void> init() async {
    if (_ready) return;
    _token = await _storage.read(key: 'token');
    final deviceId = await DeviceIdentity.id();
    _dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      if (_token != null) options.headers['Authorization'] = 'Bearer $_token';
      options.headers['X-Device-Id'] = deviceId;
      options.headers['Accept-Language'] = L10n.instance.lang;
      handler.next(options);
    }));
    // Boxed request / response logs in the `flutter run` terminal. Debug builds only.
    if (kDebugMode) {
      _dio.interceptors.add(PrettyDioLogger(
        requestBody: true,
        maxWidth: 90,
        // Never print passwords: the login and change-password requests are logged without their body.
        filter: (options, args) => args.isResponse || !_secretPaths.any(options.path.endsWith),
      ));
    }
    _ready = true;
  }

  Future<void> saveToken(String? token) async {
    _token = token;
    if (token == null) {
      await _storage.delete(key: 'token');
    } else {
      await _storage.write(key: 'token', value: token);
    }
  }

  Future<Map<String, dynamic>> get(String path, {Map<String, dynamic>? query}) =>
      _call(() => _dio.get(path, queryParameters: query));

  Future<Map<String, dynamic>> post(String path, {Object? data}) => _call(() => _dio.post(path, data: data));

  Future<Map<String, dynamic>> put(String path, {Object? data}) => _call(() => _dio.put(path, data: data));

  Future<Map<String, dynamic>> _call(Future<Response<dynamic>> Function() request) async {
    try {
      final response = await request();
      final data = response.data;
      return data is Map<String, dynamic> ? data : <String, dynamic>{};
    } on DioException catch (e) {
      throw _toApiException(e);
    }
  }

  ApiException _toApiException(DioException e) {
    final response = e.response;
    if (response == null) {
      return ApiException('${tr('offlineTitle')} ${tr('offlineText')}');
    }

    final data = response.data;
    String message = '${tr('somethingWrong')} (${response.statusCode})';
    String? code;

    if (data is Map) {
      code = data['code'] as String?;
      final errors = data['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        message = first is List && first.isNotEmpty ? first.first.toString() : first.toString();
      } else if (data['message'] is String && (data['message'] as String).isNotEmpty) {
        message = data['message'] as String;
      }
    }

    if (code != null) {
      message = L10n.instance.serverError(code) ?? message;
    }
    if (data is Map && data['errors'] is Map && (data['errors'] as Map).containsKey('login')) {
      message = tr('wrongLogin');
    }

    if (response.statusCode == 401) {
      message = tr('sessionEnded');
    }

    return ApiException(message, code: code, status: response.statusCode);
  }
}
