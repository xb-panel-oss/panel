<!DOCTYPE html>
<html lang="zh-CN">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
  <link rel="icon" href="/favicon.ico" sizes="any" />
  <link rel="apple-touch-icon" href="/brand/apple-touch-icon.png" />
  <title>{{ $title }} · 管理后台</title>
  @php
    $settings = [
      'base_url' => '/',
      'title' => $title,
      'version' => $version,
      // 后台没单独设置站点 logo 时用星屿 StarLink 默认 logo
      'logo' => $logo ?: '/brand/logo-blue-128.png',
      'secure_path' => $secure_path,
    ];
  @endphp
  <script>
    window.settings = {!! json_encode($settings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!};
  </script>
  {{-- 新版后台：源码在 admin-ui/，构建产物在 public/assets/admin-next/（由 Vite manifest 注入） --}}
  @php
    $manifestPath = public_path('assets/admin-next/.vite/manifest.json');
    $manifest = file_exists($manifestPath) ? json_decode(file_get_contents($manifestPath), true) : null;
    $entry = is_array($manifest) ? ($manifest['index.html'] ?? null) : null;
  @endphp
  @if($entry)
    @foreach(($entry['css'] ?? []) as $css)
      <link rel="stylesheet" href="/assets/admin-next/{{ $css }}" />
    @endforeach
    <script type="module" src="/assets/admin-next/{{ $entry['file'] }}"></script>
  @endif
</head>

<body>
  <div id="root">
    @unless($entry)
      <p style="font-family: sans-serif; padding: 24px">新版后台的构建产物不存在，请在 admin-ui 目录运行 <code>npm ci &amp;&amp; npm run build</code>。</p>
    @endunless
  </div>
</body>

</html>
