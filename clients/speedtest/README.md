# 星屿测速（StarLink SpeedTest）

Windows / macOS / 安卓测速客户端。界面参照 Clash 类客户端的布局习惯（左侧导航、线路分组、一键测延迟、延迟着色），品牌为星屿。

## 原理

客户端随包带 [mihomo](https://github.com/MetaCubeX/mihomo)（GPL-3.0）测速内核，作为独立进程运行：

- 只开 `127.0.0.1` 上带随机密钥的控制接口，不开代理端口、不改系统代理；
- 对每个节点调 `GET /proxies/{name}/delay`，内核用该节点真实建立 VLESS Reality / HY2 连接访问测速地址；
- 开了 `unified-delay`，结果是连上之后的一次往返，接近「你的网络 → 入口 → 中转 → 出口 → 外网」的真实链路延迟；
- 测完 3 分钟无操作自动关闭内核，关闭窗口时也会关。

## 节点从哪来（面板接口）

| 接口 | 说明 |
| --- | --- |
| `GET /api/v1/guest/speedtest/config` | 开关、测速地址、超时、提示文案、是否开放测速专用通道 |
| `GET /api/v1/guest/speedtest/nodes` | 测速专用通道：用后台指定的「测速专用账号」凭证下发全部线路（不含固定凭证节点） |
| `GET /api/v1/user/speedtest/nodes` | 已登录用户：自己套餐里的节点和凭证 |

返回 `nodes`（名称、协议、线路 premium/normal/both、地区）和 `proxies`（mihomo 配置，复用订阅的 ClashMeta 生成逻辑）。
后台设置在「订阅与节点 → 测速客户端」。

**测速专用通道开启前，节点侧必须把测速专用账号限制为只能访问测速地址**（Xray / sing-box 按用户路由，其余丢弃），否则等于公开一个免费代理。

## 开发

```bash
flutter pub get
flutter analyze
flutter test                                   # 单元测试（假内核）
STARLINK_CORE=/path/to/mihomo flutter test     # 加上真实内核联调
flutter test test_screens --update-goldens     # 生成界面截图到 test_screens/out/
python3 tool/make_icons.py                     # 重新生成应用图标
```

默认服务器地址是 https://store.sp1128.top，编译时可用 `--dart-define=PANEL_URL=...` 覆盖（用户也可以在「设置」里改）。

## 打包

`.github/workflows/speedtest-client.yml` 自动完成：从源码编译 mihomo（Windows 用 GUI 子系统，避免弹命令行窗口；macOS 合成 Intel + Apple 芯片通用版），
再构建 Windows 安装包和免安装 zip、macOS dmg（临时签名）、安卓 apk（arm64）。产物在 Actions 运行页的 Artifacts 下载。

- 面板地址：默认 https://store.sp1128.top，可用仓库变量 `SPEEDTEST_PANEL_URL` 覆盖
- 安卓正式签名（可选）：secrets `ANDROID_KEYSTORE_BASE64`、`ANDROID_KEYSTORE_PASSWORD`、`ANDROID_KEY_ALIAS`、`ANDROID_KEY_PASSWORD`。不配则用临时 debug 签名，每次构建签名不同，覆盖安装会失败，只适合测试。
- macOS 没有苹果开发者证书，首次打开要在「系统设置 → 隐私与安全性」里点「仍要打开」；Windows 没有代码签名，SmartScreen 提示时点「更多信息 → 仍要运行」。
