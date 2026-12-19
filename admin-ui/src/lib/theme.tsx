import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';

/** 三套视觉风格：soft 活泼柔和（默认）、classic 企业经典、dark 暗色科技 */
export type Theme = 'soft' | 'classic' | 'dark';
const KEY = 'XBOARD_ADMIN_NEXT_THEME';

export const THEMES: Array<{ value: Theme; label: string; desc: string }> = [
  { value: 'soft', label: '活泼柔和', desc: '紫色渐变、彩色图标、大圆角' },
  { value: 'classic', label: '企业经典', desc: '深蓝侧栏、蓝色主色、规整稳重' },
  { value: 'dark', label: '暗色科技', desc: '深色界面、紫色点缀，夜间更护眼' },
];

const ThemeContext = createContext<{ theme: Theme; setTheme: (t: Theme) => void }>({ theme: 'soft', setTheme: () => undefined });

export function useTheme() {
  return useContext(ThemeContext);
}

function initialTheme(): Theme {
  const saved = localStorage.getItem(KEY);
  if (saved === 'soft' || saved === 'classic' || saved === 'dark') return saved;
  return 'soft';
}

export function ThemeProvider({ children }: { children: ReactNode }) {
  const [theme, setThemeState] = useState<Theme>(initialTheme);
  useEffect(() => {
    document.documentElement.dataset.theme = theme;
  }, [theme]);
  const setTheme = useCallback((t: Theme) => {
    localStorage.setItem(KEY, t);
    setThemeState(t);
  }, []);
  return <ThemeContext.Provider value={{ theme, setTheme }}>{children}</ThemeContext.Provider>;
}
