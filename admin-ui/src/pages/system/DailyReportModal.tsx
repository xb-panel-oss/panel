import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Send } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { Button, Empty, Field, Select, Spinner, Switch } from '../../components/ui';
import { Modal, useFeedback } from '../../components/feedback';

interface ReportConfig {
  enable: boolean;
  hour: number;
  telegram_enabled: boolean;
  self_bound: boolean;
  recipients: string[];
  preview: string;
  timezone: string;
}

/** Telegram 每日经营日报设置（仅超级管理员） */
export function DailyReportModal({ onClose }: { onClose: () => void }) {
  const { data, loading, setData } = useAsync((signal) => api.get<{ data: ReportConfig }>('/report/config', { signal }).then((r) => r.data), []);
  return (
    <Modal open title="Telegram 每日经营日报" subtitle="每天定时把前一天的收入、订单、注册、到期、工单和告警发到 Telegram" onClose={onClose} width={720}>
      {!data ? (loading ? <Spinner /> : <Empty title="加载失败" />) : <ReportForm data={data} onSaved={setData} onClose={onClose} />}
    </Modal>
  );
}

function ReportForm({ data, onSaved, onClose }: { data: ReportConfig; onSaved: (d: ReportConfig) => void; onClose: () => void }) {
  const fb = useFeedback();
  const [enable, setEnable] = useState(data.enable);
  const [hour, setHour] = useState(String(data.hour));
  const [busy, setBusy] = useState<'save' | 'test' | null>(null);

  const save = async () => {
    setBusy('save');
    try {
      const r = await api.post<{ data: ReportConfig }>('/report/config', { enable, hour: Number(hour) });
      onSaved(r.data);
      fb.success(enable ? `已开启，每天 ${hour}:00 发送` : '已关闭日报');
      onClose();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(null);
    }
  };
  const test = async () => {
    setBusy('test');
    try {
      await api.post('/report/test');
      fb.success('已发送昨天的日报到你的 Telegram，稍等几秒查收');
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className="report-grid">
      <div className="stack" style={{ gap: 14 }}>
        <div className="sec-switch-row">
          <div>
            <b>开启每日日报</b>
            <p className="muted small">发给绑定了 Telegram、并且有「仪表盘与经营分析」权限的管理员。</p>
          </div>
          <Switch checked={enable} onChange={setEnable} />
        </div>
        <Field label="发送时间" hint={`按服务器时区（${data.timezone}）`}>
          <Select value={hour} onChange={(e) => setHour(e.target.value)} aria-label="发送时间">
            {Array.from({ length: 24 }, (_, h) => <option key={h} value={String(h)}>{String(h).padStart(2, '0')}:00</option>)}
          </Select>
        </Field>
        <div>
          <div className="field-label">收件人（{data.recipients.length}）</div>
          {data.recipients.length ? (
            <ul className="report-recipients">{data.recipients.map((e) => <li key={e}>{e}</li>)}</ul>
          ) : (
            <p className="sec-warn small" style={{ margin: '6px 0 0' }}>还没有管理员绑定 Telegram，日报发不出去。请在用户端「个人中心」绑定。</p>
          )}
        </div>
        {!data.telegram_enabled && (
          <p className="sec-warn small" style={{ margin: 0 }}>Telegram 机器人还没开启，请先到 <Link to="/settings/telegram">系统配置 → Telegram</Link> 填写机器人 Token 并开启。</p>
        )}
        <div className="row" style={{ gap: 8, marginTop: 'auto', flexWrap: 'wrap' }}>
          <Button icon={<Send size={14} />} loading={busy === 'test'} disabled={!data.telegram_enabled || !data.self_bound} onClick={test}>发给我试试</Button>
          <span className="grow" />
          <Button onClick={onClose}>取消</Button>
          <Button variant="primary" loading={busy === 'save'} onClick={save}>保存</Button>
        </div>
      </div>
      <div>
        <div className="field-label">预览（昨天的数据）</div>
        <pre className="report-preview">{data.preview.replace(/\\([_*`[])/g, '$1').replace(/\*([^*]+)\*/g, '$1')}</pre>
      </div>
    </div>
  );
}
