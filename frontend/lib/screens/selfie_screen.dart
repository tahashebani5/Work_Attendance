import 'dart:async';
import 'dart:io';
import 'dart:math' as math;

import 'package:camera/camera.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:google_mlkit_face_detection/google_mlkit_face_detection.dart';

import '../i18n.dart';
import '../models.dart';
import '../theme.dart';

class SelfieResult {
  SelfieResult(this.file, {required this.livenessPassed});

  final File file;
  final bool livenessPassed;
}

/// Camera only (no gallery).
/// A selfie uses the front camera and two steps:
///   1. Look at the camera  → exactly one face must be found.
///   2. Smile                → simple liveness check (a printed photo can't change its expression).
/// An office photo uses the back camera and one shot, with no face check.
class SelfieScreen extends StatefulWidget {
  const SelfieScreen({super.key, required this.title, this.dueAt, this.kind = PhotoKind.selfie});

  final String title;
  final PhotoKind kind;

  /// Deadline of a periodic selfie request (shows a countdown).
  final DateTime? dueAt;

  @override
  State<SelfieScreen> createState() => _SelfieScreenState();
}

class _SelfieScreenState extends State<SelfieScreen> {
  CameraController? _camera;
  final _detector = FaceDetector(
    options: FaceDetectorOptions(enableClassification: true, performanceMode: FaceDetectorMode.accurate),
  );
  Timer? _ticker;

  int _step = 0; // 0 = neutral photo, 1 = smile photo
  int _smileAttempts = 0;
  bool _busy = false;
  String? _hint;
  String? _error;
  File? _firstPhoto;

  @override
  void initState() {
    super.initState();
    _initCamera();
    if (widget.dueAt != null) {
      _ticker = Timer.periodic(const Duration(seconds: 1), (_) {
        if (mounted) setState(() {});
      });
    }
  }

  Future<void> _initCamera() async {
    try {
      final cameras = await availableCameras();
      final office = widget.kind == PhotoKind.office;
      final lens = office ? CameraLensDirection.back : CameraLensDirection.front;
      final front = cameras.where((c) => c.lensDirection == lens).toList();
      if (front.isEmpty) {
        setState(() => _error = tr(office ? 'noBackCamera' : 'noFrontCamera'));
        return;
      }
      final controller = CameraController(front.first, ResolutionPreset.medium, enableAudio: false);
      await controller.initialize();
      if (!mounted) {
        await controller.dispose();
        return;
      }
      setState(() => _camera = controller);
    } on CameraException catch (e) {
      setState(() => _error = e.code.contains('AccessDenied') ? tr('cameraDenied') : (e.description ?? e.code));
    }
  }

  @override
  void dispose() {
    _ticker?.cancel();
    _camera?.dispose();
    _detector.close();
    super.dispose();
  }

  Future<void> _capture() async {
    final camera = _camera;
    if (camera == null || _busy) return;

    setState(() {
      _busy = true;
      _hint = null;
    });

    // 1) Take the photo.
    final XFile shot;
    try {
      shot = await camera.takePicture();
    } catch (e, stack) {
      debugPrint('takePicture failed: $e\n$stack');
      if (mounted) {
        setState(() {
          _hint = kDebugMode ? '${tr('photoFailed')}\n$e' : tr('photoFailed');
          _busy = false;
        });
      }
      return;
    }
    final file = File(shot.path);

    // An office photo has no face to check.
    if (widget.kind == PhotoKind.office) {
      if (mounted) _finish(file, false);
      return;
    }

    // 2) Check the face. If face detection itself is not working on this phone,
    //    don't block the employee: send the photo, marked "no smile check".
    List<Face> faces;
    try {
      faces = await _detector.processImage(InputImage.fromFilePath(shot.path));
    } catch (e, stack) {
      debugPrint('Face detection failed: $e\n$stack');
      if (mounted) _finish(file, false);
      return;
    }

    if (!mounted) return;
    setState(() => _busy = false);

    if (faces.isEmpty) {
      setState(() => _hint = tr('noFace'));
      return;
    }
    if (faces.length > 1) {
      setState(() => _hint = tr('manyFaces'));
      return;
    }

    if (_step == 0) {
      _firstPhoto = file;
      setState(() => _step = 1);
      return;
    }

    if ((faces.first.smilingProbability ?? 0) >= 0.6) {
      _finish(file, true);
      return;
    }

    _smileAttempts++;
    setState(() => _hint = tr('noSmile'));
  }

  void _finish(File file, bool liveness) => Navigator.of(context).pop(SelfieResult(file, livenessPassed: liveness));

  String? get _countdown {
    final due = widget.dueAt;
    if (due == null) return null;
    final left = due.difference(DateTime.now());
    final s = left.isNegative ? 0 : left.inSeconds;
    return tr('timeLeft', {'t': '${s ~/ 60}:${(s % 60).toString().padLeft(2, '0')}'});
  }

  @override
  Widget build(BuildContext context) {
    final camera = _camera;
    final size = MediaQuery.of(context).size;
    // The face guide: 240×320 oval on a 390-wide screen, scaled to this phone.
    final ovalW = math.min(240.0, size.width * 0.62);
    final ovalH = ovalW * 4 / 3;
    final ovalTop = size.height * 0.23;

    return Scaffold(
      backgroundColor: const Color(0xFF111827),
      body: _error != null
          ? SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(children: [
                  Align(alignment: AlignmentDirectional.centerStart, child: _CloseButton(onTap: () => Navigator.of(context).pop())),
                  Expanded(child: Center(child: Text(_error!, textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontSize: 16)))),
                ]),
              ),
            )
          : Stack(fit: StackFit.expand, children: [
              if (camera == null)
                const Center(child: CircularProgressIndicator(color: Colors.white))
              else
                FittedBox(
                  fit: BoxFit.cover,
                  child: SizedBox(
                    width: camera.value.previewSize?.height ?? size.width,
                    height: camera.value.previewSize?.width ?? size.height,
                    child: CameraPreview(camera),
                  ),
                ),

              // Dark overlay with an oval hole and a dashed white outline (selfies only).
              if (!_office)
                IgnorePointer(
                  child: CustomPaint(
                    painter: _OvalGuidePainter(rect: Rect.fromLTWH((size.width - ovalW) / 2, ovalTop, ovalW, ovalH)),
                  ),
                ),

              SafeArea(
                child: Column(children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                    child: Row(children: [
                      _CloseButton(onTap: () => Navigator.of(context).pop()),
                      const Spacer(),
                      if (_countdown != null)
                        Container(
                          height: 32,
                          padding: const EdgeInsets.symmetric(horizontal: 14),
                          alignment: Alignment.center,
                          decoration: BoxDecoration(color: AppColors.red, borderRadius: BorderRadius.circular(16)),
                          child: Text(_countdown!, style: const TextStyle(color: Colors.white, fontSize: 14, fontWeight: FontWeight.w700)),
                        ),
                    ]),
                  ),
                  const SizedBox(height: 16),
                  if (_office)
                    Text(widget.title, style: const TextStyle(color: Colors.white, fontSize: 24, fontWeight: FontWeight.w700))
                  else ...[
                    Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                      _dot(true),
                      const SizedBox(width: 6),
                      _dot(_step == 1),
                    ]),
                    const SizedBox(height: 10),
                    Text(tr('step', {'n': _step + 1}), style: const TextStyle(color: Color(0xFFD1D5DB), fontSize: 14, fontWeight: FontWeight.w600)),
                    const SizedBox(height: 4),
                    Text(_step == 0 ? tr('lookAtCamera') : tr('nowSmile'),
                        style: const TextStyle(color: Colors.white, fontSize: 24, fontWeight: FontWeight.w700)),
                  ],
                  const Spacer(),
                  if (_hint != null)
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 40),
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                        decoration: BoxDecoration(color: AppColors.orangeSoft, borderRadius: BorderRadius.circular(20)),
                        child: Row(mainAxisSize: MainAxisSize.min, children: [
                          Icon(Icons.info_outline, size: 18, color: AppColors.orangeText2),
                          const SizedBox(width: 8),
                          Flexible(child: Text(_hint!, style: TextStyle(color: AppColors.orangeText2, fontSize: 14, fontWeight: FontWeight.w600))),
                        ]),
                      ),
                    ),
                  const SizedBox(height: 24),
                  Semantics(
                    button: true,
                    label: tr('takePhoto'),
                    child: GestureDetector(
                      onTap: _capture,
                      child: Container(
                        width: 84,
                        height: 84,
                        padding: const EdgeInsets.all(5),
                        decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 5)),
                        child: _busy
                            ? const Padding(padding: EdgeInsets.all(14), child: CircularProgressIndicator(color: Colors.white, strokeWidth: 3))
                            : Container(decoration: const BoxDecoration(shape: BoxShape.circle, color: Colors.white)),
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),
                  if (_step == 1 && _smileAttempts >= 2 && _firstPhoto != null)
                    TextButton(
                      onPressed: () => _finish(_firstPhoto!, false),
                      child: Text(tr('sendWithoutSmile'), style: const TextStyle(color: Colors.white70)),
                    )
                  else
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 40),
                      child: Text(tr(_office ? 'officePhotoHint' : 'photoPrivacy'), textAlign: TextAlign.center, style: const TextStyle(color: Color(0xFFD1D5DB), fontSize: 13)),
                    ),
                  const SizedBox(height: 32),
                ]),
              ),
            ]),
    );
  }

  bool get _office => widget.kind == PhotoKind.office;

  Widget _dot(bool on) => Container(
        width: 28,
        height: 6,
        decoration: BoxDecoration(color: on ? Colors.white : const Color(0x59FFFFFF), borderRadius: BorderRadius.circular(3)),
      );
}

class _CloseButton extends StatelessWidget {
  const _CloseButton({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: const Color(0xFF1F2937),
      shape: const CircleBorder(),
      child: IconButton(
        tooltip: tr('closeCamera'),
        icon: const Icon(Icons.close, color: Colors.white),
        onPressed: onTap,
      ),
    );
  }
}

class _OvalGuidePainter extends CustomPainter {
  _OvalGuidePainter({required this.rect});

  final Rect rect;

  @override
  void paint(Canvas canvas, Size size) {
    final oval = Path()..addOval(rect);
    final shade = Path.combine(PathOperation.difference, Path()..addRect(Offset.zero & size), oval);
    canvas.drawPath(shade, Paint()..color = const Color(0x8C111827));

    // Dashed outline.
    final paint = Paint()
      ..color = Colors.white
      ..style = PaintingStyle.stroke
      ..strokeWidth = 4;
    for (final metric in oval.computeMetrics()) {
      double d = 0;
      while (d < metric.length) {
        canvas.drawPath(metric.extractPath(d, d + 14), paint);
        d += 24;
      }
    }
  }

  @override
  bool shouldRepaint(_OvalGuidePainter old) => old.rect != rect;
}
