import 'dart:ui';

import 'package:material_ui/material_ui.dart';
import 'package:path_provider/path_provider.dart';

import 'src/core.dart';
import 'src/store.dart';
import 'src/theme.dart';
import 'src/ui/shell.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final dir = await getApplicationSupportDirectory();
  final state = AppState(dataDir: dir.path, core: MihomoCore(workDir: dir.path));
  runApp(SpeedtestApp(state: state));
  state.init();
}

class SpeedtestApp extends StatefulWidget {
  const SpeedtestApp({super.key, required this.state});
  final AppState state;

  @override
  State<SpeedtestApp> createState() => _SpeedtestAppState();
}

class _SpeedtestAppState extends State<SpeedtestApp> {
  late final AppLifecycleListener _life;

  @override
  void initState() {
    super.initState();
    // 关闭窗口 / 退到后台时停掉测速内核
    _life = AppLifecycleListener(
      onExitRequested: () async {
        await widget.state.core.stop();
        return AppExitResponse.exit;
      },
      onDetach: () => widget.state.core.stop(),
    );
  }

  @override
  void dispose() {
    _life.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: widget.state,
      builder: (context, _) => MaterialApp(
        title: '星屿测速',
        debugShowCheckedModeBanner: false,
        theme: buildTheme(Brightness.light),
        darkTheme: buildTheme(Brightness.dark),
        themeMode: widget.state.themeMode,
        home: Shell(state: widget.state),
      ),
    );
  }
}
