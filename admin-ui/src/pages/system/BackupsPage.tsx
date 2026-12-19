import { useEffect, useState } from 'react';
import { CalendarClock, CloudUpload, DatabaseBackup, Download, HardDrive, PlugZap, Trash2, TriangleAlert } from 'lucide-react';
import { api, downloadBlob } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatBytes, formatDate, formatRelative } from '../../lib/format';
import { Badge, Button, Card, Empty, Field, Input, Menu, PageHeader, Select, Spinner, Switch } from '../../components/ui';
import { useFeedback } from '../../components/feedback';
import { DataTable, type Column } from '../../components/DataTable';

interface BackupRow {
  id: number;
  filename: string;
  size: number;
  status: 'pending' | 'running' | 'success' | 'failed';
  trigger: 'manual' | 'schedule';
  operator: string | null;
  remote_status: null | 'uploaded' | 'failed' | 'deleted';
  local_available: boolean;
  error: string | null;
  duration_ms: number | null;
  created_at: number;
  finished_at: number | null;
}
interface BackupSettings {
  enable: boolean; hour: number; keep: number;
  s3_enable: boolean; s3_endpoint: string; s3_region: string; s3_bucket: string; s3_prefix: string; s3_access_key: string; s3_secret_set: boolean; s3_keep: number;
}
interface BackupData {
  list: BackupRow[];
  settings: BackupSettings;
  driver: string;
  dir: string;
  disk_free: number | false | null;
  local_total: number;
  schedule_ok: boolean;
  problem: { level: 'danger' | 'warning'; title: string; detail: string } | null;
}

const STATUS: Record<BackupRow['status'], { label: string; tone: 'neutral' | 'info' | 'success' | 'danger' }> = {
  pending: { label: '排队中', tone: 'neutral' },
  running: { label: '备份中', tone: 'info' },
  success: { label: '成功', tone: 'success' },
  failed: { label: '失败', tone: 'danger' },
};
const REMOTE: Record<string, { label: string; tone: 'success' | 'danger' | 'neutral' }> = {
  uploaded: { label: '已上传', tone: 'success' },
  failed: { label: '上传失败', tone: 'danger' },
  deleted: { label: '已按份数清理', tone: 'neutral' },
};

function isBackupData(x: unknown): x is BackupData {
  const d = x as BackupData;
  return !!d && Array.isArray(d.list) && !!d.settings && typeof d.settings.keep === 'number';
}

export default function BackupsPage() {
  const fb = useFeedback();
  const { data, loading, reload } = useAsync(
    (signal) => api.get<{ data: unknown }>('/backup/fetch', { signal }).then((r) => (isBackupData(r?.data) ? r.data : null)),
    [],
  );
  const [busy, setBusy] = useState(false);
  const active = data?.list.some((b) => b.status === 'pending' || b.status === 'running');

  // 有排队或进行中的备份时每 3 秒刷新一次
  useEffect(() => {
    if (!active) return;
    const t = window.setInterval(reload, 3000);
    return () => window.clearInterval(t);
  }, [active, reload]);

  const create = async () => {
    setBusy(true);
    try {
      await api.post('/backup/create');
      fb.success('已加入队列，1 分钟内由定时任务开始备份');
      reload();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  const download = async (b: BackupRow) => {
    try {
      const blob = await api.get<Blob>('/backup/download', { params: { id: b.id }, blob: true });
      downloadBlob(blob, b.filename);
    } catch (e) {
      fb.error(e);
    }
  };
  const drop = async (b: BackupRow) => {
    const ok = await fb.confirm({
      title: '删除这份备份？',
      description: b.remote_status === 'uploaded' ? '本地文件和对象存储里的副本都会删除，无法恢复。' : '备份文件会被删除，无法恢复。',
      confirmText: '删除',
      danger: true,
    });
    if (!ok) return;
    try {
      await api.post('/backup/drop', { id: b.id });
      fb.success('已删除');
      reload();
    } catch (e) {
      fb.error(e);
    }
  };

  if (!data) {
    return (
      <>
        <PageHeader title="数据库备份" />
        <Card>{loading ? <Spinner /> : <Empty title="加载失败" description="只有超级管理员可以查看数据库备份。" />}</Card>
      </>
    );
  }

  const lastOk = data.list.find((b) => b.status === 'success');
  const s = data.settings;
  const columns: Column<BackupRow>[] = [
    {
      key: 'created_at',
      title: '时间',
      primary: true,
      render: (b) => (
        <div className="stack" style={{ gap: 2 }}>
          <span className="cell-main nowrap">{formatDate(b.created_at)}</span>
          <span className="cell-sub mono ellipsis" style={{ maxWidth: 260 }} title={b.filename}>{b.filename}</span>
        </div>
      ),
    },
    {
      key: 'status',
      title: '状态',
      render: (b) => (
        <div className="stack" style={{ gap: 2, alignItems: 'flex-start' }}>
          <Badge tone={STATUS[b.status].tone} dot>{STATUS[b.status].label}</Badge>
          {b.status === 'failed' && b.error && <span className="cell-sub backup-error" title={b.error}>{b.error}</span>}
        </div>
      ),
    },
    {
      key: 'size',
      title: '大小',
      render: (b) => (b.status === 'success' ? (
        <div className="stack" style={{ gap: 2 }}>
          <span>{formatBytes(b.size)}</span>
          <span className="cell-sub">{b.duration_ms != null ? `用时 ${(b.duration_ms / 1000).toFixed(1)} 秒` : ''}{!b.local_available ? ' · 本地已清理' : ''}</span>
        </div>
      ) : <span className="muted">-</span>),
    },
    { key: 'trigger', title: '方式', hideOnMobile: true, render: (b) => <span className="muted">{b.trigger === 'schedule' ? '每日自动' : `手动${b.operator ? ` · ${b.operator}` : ''}`}</span> },
    {
      key: 'remote',
      title: '对象存储',
      hideOnMobile: true,
      render: (b) => (b.remote_status ? <Badge tone={REMOTE[b.remote_status].tone}>{REMOTE[b.remote_status].label}</Badge> : <span className="muted">-</span>),
    },
    {
      key: 'actions',
      title: '',
      sticky: true,
      width: 48,
      render: (b) => (
        <Menu
          items={[
            { label: '下载', icon: <Download size={15} />, disabled: !b.local_available, onClick: () => download(b) },
            { divider: true, label: '' },
            { label: '删除', icon: <Trash2 size={15} />, danger: true, disabled: b.status === 'pending' || b.status === 'running', onClick: () => drop(b) },
          ]}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="数据库备份"
        description="把整个数据库导出成 .sql.gz 文件，保存在服务器上，也可以同时上传到 R2 / S3 等对象存储"
        actions={<Button variant="primary" icon={<DatabaseBackup size={16} />} loading={busy || !!active} onClick={create}>{active ? '备份中…' : '立即备份'}</Button>}
      />

      {!data.schedule_ok && (
        <div className="backup-callout is-danger" role="alert">
          <TriangleAlert size={16} />
          <span>两分钟内没有检测到定时任务运行。立即备份和每日备份都由 <span className="code-chip">schedule:run</span> 执行，定时任务不运行时备份会一直排队。</span>
        </div>
      )}
      {data.problem && (
        <div className={`backup-callout is-${data.problem.level}`} role="alert">
          <TriangleAlert size={16} />
          <span><b>{data.problem.title}</b>{data.problem.detail ? `：${data.problem.detail}` : ''}</span>
        </div>
      )}

      <div className="kpi-strip kpi-strip-4">
        <div className="kpi-mini">
          <span><DatabaseBackup size={13} /> 最近一次成功</span>
          <b>{lastOk ? formatRelative(lastOk.created_at) : '还没有'}</b>
          <small className="muted">{lastOk ? formatBytes(lastOk.size) : '点右上角立即备份'}</small>
        </div>
        <div className="kpi-mini">
          <span><CalendarClock size={13} /> 每日自动备份</span>
          <b>{s.enable ? `每天 ${String(s.hour).padStart(2, '0')}:00` : '未开启'}</b>
          <small className="muted">本地保留 {s.keep} 份</small>
        </div>
        <div className="kpi-mini">
          <span><CloudUpload size={13} /> 对象存储</span>
          <b>{s.s3_enable ? s.s3_bucket : '未开启'}</b>
          <small className="muted">{s.s3_enable ? `远端保留 ${s.s3_keep} 份` : '只存在服务器本地'}</small>
        </div>
        <div className="kpi-mini">
          <span><HardDrive size={13} /> 本地占用</span>
          <b>{formatBytes(data.local_total)}</b>
          <small className="muted">{typeof data.disk_free === 'number' ? `磁盘剩余 ${formatBytes(data.disk_free)}` : ''}</small>
        </div>
      </div>

      <Card padded={false} className="backup-list">
        <DataTable columns={columns} rows={data.list} rowKey={(b) => b.id} loading={loading && !data} empty={<Empty icon={<DatabaseBackup size={22} />} title="还没有备份" description="点右上角「立即备份」做第一份，确认能正常导出后再开启每日自动备份。" />} />
      </Card>

      <BackupSettingsCard key={JSON.stringify(s)} settings={s} driver={data.driver} dir={data.dir} onSaved={reload} />
    </>
  );
}

function BackupSettingsCard({ settings, driver, dir, onSaved }: { settings: BackupSettings; driver: string; dir: string; onSaved: () => void }) {
  const fb = useFeedback();
  const [f, setF] = useState({ ...settings, s3_secret_key: '' });
  const [busy, setBusy] = useState<'' | 'save' | 'test'>('');
  const set = <K extends keyof typeof f>(k: K, v: (typeof f)[K]) => setF((x) => ({ ...x, [k]: v }));
  const payload = () => ({
    enable: f.enable, hour: Number(f.hour), keep: Number(f.keep),
    s3_enable: f.s3_enable, s3_endpoint: f.s3_endpoint, s3_region: f.s3_region, s3_bucket: f.s3_bucket, s3_prefix: f.s3_prefix,
    s3_access_key: f.s3_access_key, s3_secret_key: f.s3_secret_key, s3_keep: Number(f.s3_keep),
  });
  const save = async () => {
    setBusy('save');
    try {
      await api.post('/backup/config', payload());
      fb.success('备份设置已保存');
      onSaved();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy('');
    }
  };
  const test = async () => {
    setBusy('test');
    try {
      await api.post('/backup/test', payload());
      fb.success('连接成功：已写入并删除一个测试文件');
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy('');
    }
  };
  const restore = driver === 'sqlite' ? 'gunzip -c 备份文件.sql.gz | sqlite3 新库.sqlite' : 'gunzip -c 备份文件.sql.gz | mysql -u 用户名 -p 数据库名';

  return (
    <div className="status-grid backup-settings">
      <Card title="每日自动备份">
        <div className="stack" style={{ gap: 14 }}>
          <Switch checked={f.enable} onChange={(v) => set('enable', v)} label="每天自动备份一次" />
          <div className="form-grid">
            <Field label="备份时间" hint="服务器时区，建议选凌晨访问少的时候">
              <Select value={String(f.hour)} onChange={(e) => set('hour', Number(e.target.value))} disabled={!f.enable}>
                {Array.from({ length: 24 }, (_, h) => <option key={h} value={h}>{String(h).padStart(2, '0')}:00</option>)}
              </Select>
            </Field>
            <Field label="本地保留" hint="超出的旧备份自动删除（手动备份也算）">
              <Input type="number" inputMode="numeric" min={1} max={90} value={f.keep} onChange={(e) => set('keep', Number(e.target.value))} suffix="份" />
            </Field>
          </div>
          <p className="muted small" style={{ margin: 0 }}>
            文件保存在 <span className="code-chip">{dir}</span>。只存在同一台服务器上的备份挡不住服务器整机故障，建议同时开启对象存储。
          </p>
          <p className="muted small" style={{ margin: 0 }}>恢复方法：<span className="code-chip">{restore}</span></p>
        </div>
      </Card>
      <Card title="同时上传到对象存储" extra={<Switch checked={f.s3_enable} onChange={(v) => set('s3_enable', v)} />}>
        <div className="stack" style={{ gap: 14 }}>
          <div className="form-grid">
            <Field label="地址（Endpoint）" full hint="R2：https://<账户ID>.r2.cloudflarestorage.com；S3：https://s3.<区域>.amazonaws.com">
              <Input value={f.s3_endpoint} onChange={(e) => set('s3_endpoint', e.target.value)} placeholder="https://" disabled={!f.s3_enable} />
            </Field>
            <Field label="存储桶（Bucket）">
              <Input value={f.s3_bucket} onChange={(e) => set('s3_bucket', e.target.value)} disabled={!f.s3_enable} />
            </Field>
            <Field label="区域（Region）" hint="R2 填 auto">
              <Input value={f.s3_region} onChange={(e) => set('s3_region', e.target.value)} placeholder="auto" disabled={!f.s3_enable} />
            </Field>
            <Field label="Access Key">
              <Input value={f.s3_access_key} onChange={(e) => set('s3_access_key', e.target.value)} autoComplete="off" disabled={!f.s3_enable} />
            </Field>
            <Field label="Secret Key" hint={settings.s3_secret_set ? '已保存，留空表示不修改' : '加密保存，保存后不再显示'}>
              <Input type="password" value={f.s3_secret_key} onChange={(e) => set('s3_secret_key', e.target.value)} autoComplete="new-password" placeholder={settings.s3_secret_set ? '••••••••' : ''} disabled={!f.s3_enable} />
            </Field>
            <Field label="目录前缀">
              <Input value={f.s3_prefix} onChange={(e) => set('s3_prefix', e.target.value)} placeholder="xboard-backup" disabled={!f.s3_enable} />
            </Field>
            <Field label="远端保留">
              <Input type="number" inputMode="numeric" min={1} max={365} value={f.s3_keep} onChange={(e) => set('s3_keep', Number(e.target.value))} suffix="份" disabled={!f.s3_enable} />
            </Field>
          </div>
          <p className="muted small" style={{ margin: 0 }}>建议给这个密钥只开这一个存储桶的读写权限。</p>
        </div>
      </Card>
      <div className="backup-actions">
        <Button icon={<PlugZap size={15} />} loading={busy === 'test'} disabled={!f.s3_enable || !!busy} onClick={test}>测试对象存储</Button>
        <Button variant="primary" loading={busy === 'save'} disabled={!!busy} onClick={save}>保存设置</Button>
      </div>
    </div>
  );
}
