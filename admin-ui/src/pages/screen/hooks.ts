import { useCallback, useEffect, useRef, useState } from 'react';
import { api } from '../../lib/api';
import type { ScreenData } from './types';

const POLL_MS = 15_000;

/**
 * 每 15 秒取一次整屏数据。请求失败时保留上一份数据并标记 stale，恢复后自动清除；
 * 页面切到后台时暂停，切回来立刻刷新。
 */
export function useScreenData() {
  const [data, setData] = useState<ScreenData | null>(null);
  const [failed, setFailed] = useState(false);
  /** 服务器时间 − 本机时间（毫秒），时钟和「今天」都以服务器为准 */
  const skew = useRef(0);
  const [tick, setTick] = useState(0);

  useEffect(() => {
    let timer = 0;
    let ctrl: AbortController | null = null;
    const load = async () => {
      window.clearTimeout(timer);
      ctrl?.abort();
      const c = new AbortController();
      ctrl = c;
      const timeout = window.setTimeout(() => c.abort(), 20_000);
      try {
        const r = await api.get<{ data: ScreenData }>('/stat/getScreen', { signal: c.signal });
        if (ctrl !== c) return;
        skew.current = r.data.now * 1000 - Date.now();
        setData(r.data);
        setFailed(false);
      } catch {
        if (ctrl !== c) return;
        setFailed(true);
      } finally {
        window.clearTimeout(timeout);
        if (ctrl === c && !document.hidden) timer = window.setTimeout(load, POLL_MS);
      }
    };
    const onVisible = () => {
      if (document.hidden) window.clearTimeout(timer);
      else void load();
    };
    void load();
    document.addEventListener('visibilitychange', onVisible);
    return () => {
      document.removeEventListener('visibilitychange', onVisible);
      window.clearTimeout(timer);
      const c = ctrl;
      ctrl = null;
      c?.abort();
    };
  }, [tick]);

  return { data, failed, skew, reload: useCallback(() => setTick((t) => t + 1), []) };
}

/** 元素尺寸（CSS 像素） */
export function useSize<T extends HTMLElement>() {
  const ref = useRef<T>(null);
  const [size, setSize] = useState({ w: 0, h: 0 });
  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    const ro = new ResizeObserver(([e]) => setSize({ w: Math.round(e.contentRect.width), h: Math.round(e.contentRect.height) }));
    ro.observe(el);
    return () => ro.disconnect();
  }, []);
  return { ref, ...size };
}

const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/** 数字变化时用 0.7 秒过渡到新值，第一次直接显示 */
export function useTween(value: number): number {
  const [shown, setShown] = useState(value);
  const from = useRef(value);
  useEffect(() => {
    const start = from.current;
    if (start === value) return;
    if (reduceMotion()) {
      from.current = value;
      setShown(value);
      return;
    }
    const t0 = performance.now();
    let raf = 0;
    const step = (t: number) => {
      const p = Math.min(1, (t - t0) / 700);
      const v = p >= 1 ? value : start + (value - start) * (1 - Math.pow(1 - p, 3));
      from.current = v;
      setShown(v);
      if (p < 1) raf = requestAnimationFrame(step);
    };
    raf = requestAnimationFrame(step);
    return () => cancelAnimationFrame(raf);
  }, [value]);
  return shown;
}

export function useFullscreen() {
  const [active, setActive] = useState(() => !!document.fullscreenElement);
  useEffect(() => {
    const on = () => setActive(!!document.fullscreenElement);
    document.addEventListener('fullscreenchange', on);
    return () => {
      document.removeEventListener('fullscreenchange', on);
      if (document.fullscreenElement) void document.exitFullscreen().catch(() => undefined);
    };
  }, []);
  const toggle = useCallback(() => {
    if (document.fullscreenElement) void document.exitFullscreen().catch(() => undefined);
    else void document.documentElement.requestFullscreen({ navigationUI: 'hide' }).catch(() => undefined);
  }, []);
  // iPhone 的 Safari 不支持网页全屏，这时不显示按钮
  return { active, toggle, supported: !!document.fullscreenEnabled };
}

/** 大屏打开期间不让显示器休眠（浏览器支持时） */
export function useWakeLock() {
  useEffect(() => {
    let lock: WakeLockSentinel | null = null;
    let alive = true;
    const request = () => {
      if (document.hidden || !('wakeLock' in navigator)) return;
      navigator.wakeLock.request('screen').then((l) => {
        if (alive) lock = l;
        else void l.release();
      }).catch(() => undefined);
    };
    request();
    document.addEventListener('visibilitychange', request);
    return () => {
      alive = false;
      document.removeEventListener('visibilitychange', request);
      void lock?.release().catch(() => undefined);
    };
  }, []);
}

/** 鼠标 4 秒没动返回 true，用来在全屏时收起按钮和光标 */
export function useIdle(enabled: boolean): boolean {
  const [idle, setIdle] = useState(false);
  useEffect(() => {
    if (!enabled) return;
    let timer = 0;
    const wake = () => {
      setIdle(false);
      window.clearTimeout(timer);
      timer = window.setTimeout(() => setIdle(true), 4000);
    };
    wake();
    const events = ['pointermove', 'pointerdown', 'keydown'] as const;
    events.forEach((e) => window.addEventListener(e, wake));
    return () => {
      window.clearTimeout(timer);
      events.forEach((e) => window.removeEventListener(e, wake));
    };
  }, [enabled]);
  return enabled && idle;
}
