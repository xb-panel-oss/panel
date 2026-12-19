"""用星屿 StarLink 品牌 logo 生成测速客户端的应用图标。用法：python3 tool/make_icons.py

源图：assets/brand/logo-blue-1024.png（蓝底白色标志，正方形，2026-12-17 新 logo）。
- macOS / Windows：留边 + 圆角，和系统其他应用图标的尺寸观感一致
- 安卓：整块方形，启动器自己会裁成圆角/圆形
"""
import os

from PIL import Image, ImageDraw

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SRC = os.path.join(ROOT, "assets/brand/logo-blue-1024.png")


def source() -> Image.Image:
    return Image.open(SRC).convert("RGBA").resize((1024, 1024), Image.LANCZOS)


def rounded(pad: int = 100, radius: int = 185) -> Image.Image:
    s = 1024
    inner = s - pad * 2
    logo = source().resize((inner, inner), Image.LANCZOS)
    mask = Image.new("L", (inner, inner), 0)
    ImageDraw.Draw(mask).rounded_rectangle((0, 0, inner - 1, inner - 1), radius=radius, fill=255)
    img = Image.new("RGBA", (s, s), (0, 0, 0, 0))
    img.paste(logo, (pad, pad), mask)
    return img


def main():
    base = rounded()
    mac = os.path.join(ROOT, "macos/Runner/Assets.xcassets/AppIcon.appiconset")
    for n in (16, 32, 64, 128, 256, 512, 1024):
        base.resize((n, n), Image.LANCZOS).save(os.path.join(mac, f"app_icon_{n}.png"))
    # Windows 小尺寸留边少一点，任务栏里更清楚
    rounded(pad=40, radius=200).save(
        os.path.join(ROOT, "windows/runner/resources/app_icon.ico"),
        sizes=[(16, 16), (24, 24), (32, 32), (48, 48), (64, 64), (128, 128), (256, 256)],
    )
    res = os.path.join(ROOT, "android/app/src/main/res")
    full = source()
    for d, n in (("mdpi", 48), ("hdpi", 72), ("xhdpi", 96), ("xxhdpi", 144), ("xxxhdpi", 192)):
        full.resize((n, n), Image.LANCZOS).save(os.path.join(res, f"mipmap-{d}", "ic_launcher.png"))


if __name__ == "__main__":
    main()
