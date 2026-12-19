@php
  $rawPalette = (string) ($theme_config['theme_color'] ?? 'tech_blue');
  $slPalette = match ($rawPalette) {
    'obsidian', 'black' => 'obsidian',
    'warm_ivory' => 'warm_ivory',
    default => 'tech_blue',
  };
@endphp
<!doctype html>
<html lang="zh-CN" data-sl-palette="{{$slPalette}}">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover" />
  <link rel="icon" href="/favicon.ico" sizes="any" />
  <link rel="icon" type="image/png" sizes="32x32" href="/brand/favicon-32.png" />
  <link rel="apple-touch-icon" href="/brand/apple-touch-icon.png" />
  <link rel="stylesheet" href="/brand/brand.css?v={{ urlencode($version) }}" />
  <title>{{$title}}</title>
  <link rel="stylesheet" href="/theme/{{$theme}}/assets/ios-app.css?v={{ urlencode($version) }}" />
</head>

<body class="sl-ios-body">
  <script>
    window.routerBase = "/";
    window.settings = {
      title: @json($title),
      assets_path: '/theme/{{$theme}}/assets',
      theme: {
        color: '{{ $theme_config['theme_color'] ?? "tech_blue" }}'
      },
      version: @json($version),
      background_url: @json($theme_config['background_url'] ?? ''),
      description: @json($description),
      i18n: ['zh-CN', 'en-US', 'ja-JP', 'vi-VN', 'ko-KR', 'zh-TW', 'fa-IR'],
      logo: @json($logo)
    };
  </script>
  <div id="app"></div>
  <script src="/theme/{{$theme}}/assets/ios-qr.js?v={{ urlencode($version) }}"></script>
  <script src="/theme/{{$theme}}/assets/ios-app.js?v={{ urlencode($version) }}"></script>
  {!! $theme_config['custom_html'] ?? '' !!}
</body>

</html>
