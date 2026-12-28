"use client";

import React, { useState, useEffect, useCallback } from 'react';
import { Card, CardHeader, CardTitle, CardDescription, CardContent, CardFooter } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { get, put, post } from '@/lib/api/client';
import { toast } from 'sonner';
import {
  Clock,
  ShieldCheck,
  Mail,
  RefreshCw,
  Loader2,
  CheckCircle2,
  Sliders,
  BellRing
} from 'lucide-react';

export interface WebsiteAutomationRulesData {
  id?: number;
  workspace_id?: number;
  website_id?: number;
  sync_gsc_enabled: boolean;
  sync_ga4_enabled: boolean;
  rank_tracking_enabled: boolean;
  anomaly_scan_enabled: boolean;
  alert_ranking_drop_threshold: number;
  alert_traffic_drop_percentage: number;
  email_notifications_enabled: boolean;
  autopilot_mode?: 'manual' | 'semi_auto' | 'full_auto';
  publish_schedule_hours?: string[];
  publish_days_of_week?: number[];
  articles_per_day_limit?: number;
  min_qa_score_for_auto_publish?: number;
  auto_ping_index_enabled?: boolean;
  auto_refresh_enabled?: boolean;
  weekly_digest_enabled?: boolean;
  timezone?: string;
  updated_at?: string;
}

interface AutomationSettingsCardProps {
  websiteId: number;
  websiteName: string;
  domain: string;
  className?: string;
}

export function AutomationSettingsCard({
  websiteId,
  websiteName,
  domain,
  className = '',
}: AutomationSettingsCardProps) {
  const [loading, setLoading] = useState<boolean>(true);
  const [saving, setSaving] = useState<boolean>(false);
  const [triggering, setTriggering] = useState<boolean>(false);

  const [rules, setRules] = useState<WebsiteAutomationRulesData>({
    sync_gsc_enabled: true,
    sync_ga4_enabled: true,
    rank_tracking_enabled: true,
    anomaly_scan_enabled: true,
    alert_ranking_drop_threshold: 3,
    alert_traffic_drop_percentage: 20,
    email_notifications_enabled: true,
    autopilot_mode: 'semi_auto',
    publish_schedule_hours: ['08:30', '14:00', '20:00'],
    publish_days_of_week: [1, 2, 3, 4, 5, 6, 7],
    articles_per_day_limit: 2,
    min_qa_score_for_auto_publish: 90,
    auto_ping_index_enabled: true,
    auto_refresh_enabled: false,
    weekly_digest_enabled: true,
    timezone: 'Asia/Ho_Chi_Minh',
  });
  const [newHourInput, setNewHourInput] = useState('09:00');

  const fetchRules = useCallback(async () => {
    try {
      setLoading(true);
      const res = await get<{ success: boolean; data: WebsiteAutomationRulesData }>(
        `/websites/${websiteId}/automation-rules`
      );
      if (res && res.data) {
        setRules(res.data);
      }
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Không thể tải quy tắc tự động hóa';
      toast.error(msg);
    } finally {
      setLoading(false);
    }
  }, [websiteId]);

  useEffect(() => {
    if (websiteId) {
      fetchRules();
    }
  }, [websiteId, fetchRules]);

  const handleSave = async () => {
    try {
      setSaving(true);
      const res = await put<{ success: boolean; message: string; data: WebsiteAutomationRulesData }>(
        `/websites/${websiteId}/automation-rules`,
        rules
      );
      if (res && res.data) {
        setRules(res.data);
        toast.success(res.message || 'Cập nhật cấu hình tự động hóa thành công');
      }
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Lỗi khi lưu cấu hình';
      toast.error(msg);
    } finally {
      setSaving(false);
    }
  };

  const handleManualTrigger = async () => {
    try {
      setTriggering(true);
      const res = await post<{ success: boolean; message: string }>(
        `/websites/${websiteId}/automation-rules/trigger`,
        { service: 'all' }
      );
      toast.success(res.message || 'Đã kích hoạt tác vụ đồng bộ SEO trong nền.');
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Lỗi khi kích hoạt đồng bộ';
      toast.error(msg);
    } finally {
      setTriggering(false);
    }
  };

  if (loading) {
    return (
      <Card className={className}>
        <CardContent className="flex flex-col items-center justify-center py-12">
          <Loader2 className="h-8 w-8 animate-spin text-[#2583E9] mb-2" />
          <p className="text-sm text-[#667085]">Đang tải cấu hình tự động hóa...</p>
        </CardContent>
      </Card>
    );
  }

  return (
    <Card className={`overflow-hidden pt-0 ${className}`}>
      <CardHeader className="bg-[#F8FAFC] border-b border-[#E8EDF3] pt-5 pb-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="space-y-1">
            <div className="flex items-center gap-2">
              <CardTitle className="text-base font-semibold text-[#172B4D]">
                Quy Tắc Tự Động Hóa: {websiteName}
              </CardTitle>
              <Badge variant="outline" className="text-xs font-medium text-[#667085]">
                {domain}
              </Badge>
            </div>
            <CardDescription className="text-xs text-[#667085]">
              Quản lý bật/tắt lịch trình quét định kỳ, ngưỡng kích hoạt cảnh báo thông minh và kênh thông báo.
            </CardDescription>
          </div>
          <div className="flex items-center gap-2">
            <Badge className="bg-[#ECFDF5] text-[#16A36A] border-[#16A36A]/20 flex items-center gap-1.5 py-1 px-2.5">
              <ShieldCheck className="h-3.5 w-3.5" />
              <span className="whitespace-nowrap text-xs">Distributed Lock (60m)</span>
            </Badge>
          </div>
        </div>
      </CardHeader>

      <CardContent className="space-y-6 pt-2">
        {/* Section 0: Autopilot Publishing & Guardrails */}
        <div className="space-y-4 pb-5 border-b border-[#E8EDF3]">
          <div className="flex items-center justify-between flex-wrap gap-2">
            <div className="flex items-center gap-2 text-sm font-semibold text-[#172B4D]">
              <ShieldCheck className="h-4 w-4 text-[#16A36A]" />
              <span>Chế độ Tự Động Hóa &amp; Khung Giờ Đăng Bài (Autopilot Guardrails)</span>
            </div>
            <Badge className="bg-[#EAF3FF] text-[#2583E9] text-[11px]">
              Múi giờ: {rules.timezone || 'Asia/Ho_Chi_Minh'}
            </Badge>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
            {([
              {
                key: 'manual',
                title: 'Gợi ý (Manual)',
                desc: 'AI viết xong lưu nháp, người dùng tự rà soát & bấm đăng.',
              },
              {
                key: 'semi_auto',
                title: 'Duyệt 1-Click (Khuyên dùng)',
                desc: 'Tự viết, tự QA ≥ 90, gửi đề xuất để duyệt 1-Click lên lịch.',
              },
              {
                key: 'full_auto',
                title: 'Tự chạy toàn phần (Full-Auto)',
                desc: 'Tự viết → QA ≥ 90 → Tự đăng đúng khung giờ vàng → Ping Index.',
              },
            ] as const).map((mode) => {
              const active = (rules.autopilot_mode || 'semi_auto') === mode.key;
              return (
                <button
                  key={mode.key}
                  type="button"
                  onClick={() => setRules({ ...rules, autopilot_mode: mode.key })}
                  className={`text-left rounded-[12px] border p-3.5 transition-all cursor-pointer ${
                    active
                      ? 'border-[#2583E9] bg-[#EAF3FF]/60 ring-1 ring-[#2583E9]/25'
                      : 'border-[#E8EDF3] bg-white hover:border-[#D5DFEC]'
                  }`}
                >
                  <p className="text-xs font-semibold text-[#172B4D]">{mode.title}</p>
                  <p className="mt-1 text-[11px] text-[#667085]">{mode.desc}</p>
                </button>
              );
            })}
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div className="space-y-1.5">
              <Label className="text-xs font-medium text-[#172B4D]">Khung giờ đăng bài tự động</Label>
              <div className="flex flex-wrap items-center gap-1.5">
                {(rules.publish_schedule_hours && rules.publish_schedule_hours.length > 0
                  ? rules.publish_schedule_hours
                  : ['08:30', '14:00', '20:00']
                ).map((hr) => (
                  <span
                    key={hr}
                    className="inline-flex items-center gap-1 rounded-full bg-[#EAF3FF] px-2.5 py-1 text-xs font-mono font-semibold text-[#2583E9]"
                  >
                    {hr}
                    <button
                      type="button"
                      onClick={() =>
                        setRules({
                          ...rules,
                          publish_schedule_hours: (rules.publish_schedule_hours || []).filter((h) => h !== hr),
                        })
                      }
                      className="text-[#2583E9]/70 hover:text-[#E35D5B] cursor-pointer"
                    >
                      ×
                    </button>
                  </span>
                ))}
              </div>
              <div className="flex items-center gap-1.5 pt-1">
                <Input
                  type="time"
                  value={newHourInput}
                  onChange={(e) => setNewHourInput(e.target.value)}
                  className="h-8 w-28 text-xs font-mono"
                />
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  className="h-8 text-xs"
                  onClick={() => {
                    const current = rules.publish_schedule_hours || ['08:30', '14:00', '20:00'];
                    if (newHourInput && !current.includes(newHourInput)) {
                      setRules({
                        ...rules,
                        publish_schedule_hours: [...current, newHourInput].sort(),
                      });
                    }
                  }}
                >
                  + Thêm giờ
                </Button>
              </div>
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="articles_per_day" className="text-xs font-medium text-[#172B4D]">
                Giới hạn đăng tối đa / ngày
              </Label>
              <div className="flex items-center gap-2">
                <Input
                  id="articles_per_day"
                  type="number"
                  min={1}
                  max={20}
                  value={rules.articles_per_day_limit ?? 2}
                  onChange={(e) =>
                    setRules({ ...rules, articles_per_day_limit: parseInt(e.target.value, 10) || 1 })
                  }
                  className="w-20 text-center font-mono text-sm"
                />
                <span className="text-xs text-[#667085]">bài / ngày</span>
              </div>
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="min_qa_auto" className="text-xs font-medium text-[#172B4D]">
                Ngưỡng QA tối thiểu để tự đăng
              </Label>
              <div className="flex items-center gap-2">
                <Input
                  id="min_qa_auto"
                  type="number"
                  min={50}
                  max={100}
                  value={rules.min_qa_score_for_auto_publish ?? 90}
                  onChange={(e) =>
                    setRules({ ...rules, min_qa_score_for_auto_publish: parseInt(e.target.value, 10) || 90 })
                  }
                  className="w-20 text-center font-mono text-sm"
                />
                <span className="text-xs text-[#667085]">/ 100 điểm</span>
              </div>
            </div>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
            <label className="flex items-center justify-between p-3 rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] cursor-pointer">
              <span className="text-xs font-medium text-[#172B4D]">Auto-Ping Index sau đăng</span>
              <input
                type="checkbox"
                checked={rules.auto_ping_index_enabled ?? true}
                onChange={(e) => setRules({ ...rules, auto_ping_index_enabled: e.target.checked })}
                className="h-4 w-4 accent-[#2583E9]"
              />
            </label>
            <label className="flex items-center justify-between p-3 rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] cursor-pointer">
              <span className="text-xs font-medium text-[#172B4D]">Aura tự Refresh bài tụt hạng</span>
              <input
                type="checkbox"
                checked={rules.auto_refresh_enabled ?? false}
                onChange={(e) => setRules({ ...rules, auto_refresh_enabled: e.target.checked })}
                className="h-4 w-4 accent-[#2583E9]"
              />
            </label>
            <label className="flex items-center justify-between p-3 rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] cursor-pointer">
              <span className="text-xs font-medium text-[#172B4D]">Báo cáo SEO tuần tự động</span>
              <input
                type="checkbox"
                checked={rules.weekly_digest_enabled ?? true}
                onChange={(e) => setRules({ ...rules, weekly_digest_enabled: e.target.checked })}
                className="h-4 w-4 accent-[#2583E9]"
              />
            </label>
          </div>
        </div>

        {/* Section 1: Schedule Toggles */}
        <div className="space-y-3">
          <div className="flex items-center gap-2 text-sm font-semibold text-[#172B4D]">
            <Clock className="h-4 w-4 text-[#2583E9]" />
            <span>Lịch Trình Tự Động Định Kỳ (Daily Automated Tasks)</span>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3.5">
            {/* GSC Task */}
            <div className="flex items-start justify-between p-3.5 rounded-[12px] border border-[#E8EDF3] bg-white hover:border-[#D5DFEC] transition-colors">
              <div className="space-y-1 pr-2">
                <div className="flex items-center gap-2">
                  <span className="text-sm font-medium text-[#172B4D]">Đồng bộ Search Console</span>
                  <Badge variant="secondary" className="text-[10px] px-2 py-0 font-mono">
                    02:00
                  </Badge>
                </div>
                <p className="text-xs text-[#667085]">
                  Tự động đồng bộ Clicks, Impressions, CTR, Vị trí từ GSC API (0 AI credit).
                </p>
              </div>
              <input
                type="checkbox"
                id="sync_gsc"
                checked={rules.sync_gsc_enabled}
                onChange={(e) => setRules({ ...rules, sync_gsc_enabled: e.target.checked })}
                className="mt-1 h-4 w-4 rounded border-[#E8EDF3] accent-[#2583E9] cursor-pointer"
              />
            </div>

            {/* GA4 Task */}
            <div className="flex items-start justify-between p-3.5 rounded-[12px] border border-[#E8EDF3] bg-white hover:border-[#D5DFEC] transition-colors">
              <div className="space-y-1 pr-2">
                <div className="flex items-center gap-2">
                  <span className="text-sm font-medium text-[#172B4D]">Đồng bộ Google Analytics 4</span>
                  <Badge variant="secondary" className="text-[10px] px-2 py-0 font-mono">
                    03:00
                  </Badge>
                </div>
                <p className="text-xs text-[#667085]">
                  Cập nhật Sessions, Tỷ lệ tương tác, Thời lượng truy cập theo bài viết.
                </p>
              </div>
              <input
                type="checkbox"
                id="sync_ga4"
                checked={rules.sync_ga4_enabled}
                onChange={(e) => setRules({ ...rules, sync_ga4_enabled: e.target.checked })}
                className="mt-1 h-4 w-4 rounded border-[#E8EDF3] accent-[#2583E9] cursor-pointer"
              />
            </div>

            {/* Rank Tracker Task */}
            <div className="flex items-start justify-between p-3.5 rounded-[12px] border border-[#E8EDF3] bg-white hover:border-[#D5DFEC] transition-colors">
              <div className="space-y-1 pr-2">
                <div className="flex items-center gap-2">
                  <span className="text-sm font-medium text-[#172B4D]">Kiểm tra Thứ Hạng (Serper)</span>
                  <Badge variant="secondary" className="text-[10px] px-2 py-0 font-mono">
                    04:00
                  </Badge>
                </div>
                <p className="text-xs text-[#667085]">
                  Cào Top 100 Google SERP cho các từ khóa theo dõi và lưu vết lịch sử.
                </p>
              </div>
              <input
                type="checkbox"
                id="rank_tracking"
                checked={rules.rank_tracking_enabled}
                onChange={(e) => setRules({ ...rules, rank_tracking_enabled: e.target.checked })}
                className="mt-1 h-4 w-4 rounded border-[#E8EDF3] accent-[#2583E9] cursor-pointer"
              />
            </div>

            {/* Anomaly Scan Task */}
            <div className="flex items-start justify-between p-3.5 rounded-[12px] border border-[#E8EDF3] bg-white hover:border-[#D5DFEC] transition-colors">
              <div className="space-y-1 pr-2">
                <div className="flex items-center gap-2">
                  <span className="text-sm font-medium text-[#172B4D]">Quét Bất Thường & Cơ Hội</span>
                  <Badge variant="secondary" className="text-[10px] px-2 py-0 font-mono">
                    05:00
                  </Badge>
                </div>
                <p className="text-xs text-[#667085]">
                  Chạy Heuristics phát hiện tụt hạng, traffic decay, cannibalization (0 credit).
                </p>
              </div>
              <input
                type="checkbox"
                id="anomaly_scan"
                checked={rules.anomaly_scan_enabled}
                onChange={(e) => setRules({ ...rules, anomaly_scan_enabled: e.target.checked })}
                className="mt-1 h-4 w-4 rounded border-[#E8EDF3] accent-[#2583E9] cursor-pointer"
              />
            </div>
          </div>
        </div>

        {/* Section 2: Alert Thresholds */}
        <div className="space-y-3 pt-4 border-t border-[#E8EDF3]">
          <div className="flex items-center gap-2 text-sm font-semibold text-[#172B4D]">
            <Sliders className="h-4 w-4 text-[#E9A23B]" />
            <span>Ngưỡng Kích Hoạt Cảnh Báo Nghiêm Trọng (Alert Thresholds)</span>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="space-y-1.5">
              <Label htmlFor="drop_threshold" className="text-xs font-medium text-[#172B4D]">
                Ngưỡng tụt hạng từ khóa (Ranking Drop Threshold)
              </Label>
              <div className="flex items-center gap-2">
                <Input
                  id="drop_threshold"
                  type="number"
                  min={1}
                  max={50}
                  value={rules.alert_ranking_drop_threshold}
                  onChange={(e) =>
                    setRules({
                      ...rules,
                      alert_ranking_drop_threshold: parseInt(e.target.value, 10) || 1,
                    })
                  }
                  className="w-24 text-center font-mono text-sm"
                />
                <span className="text-xs text-[#667085]">
                  bậc (Cảnh báo khi từ khóa tụt quá mức này trong 7 ngày)
                </span>
              </div>
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="traffic_drop" className="text-xs font-medium text-[#172B4D]">
                Ngưỡng suy giảm lưu lượng (Traffic Decay Threshold)
              </Label>
              <div className="flex items-center gap-2">
                <Input
                  id="traffic_drop"
                  type="number"
                  min={5}
                  max={90}
                  value={rules.alert_traffic_drop_percentage}
                  onChange={(e) =>
                    setRules({
                      ...rules,
                      alert_traffic_drop_percentage: parseInt(e.target.value, 10) || 5,
                    })
                  }
                  className="w-24 text-center font-mono text-sm"
                />
                <span className="text-xs text-[#667085]">
                  % (Cảnh báo khi clicks hoặc sessions giảm vượt mức này)
                </span>
              </div>
            </div>
          </div>
        </div>

        {/* Section 3: Notification Channels */}
        <div className="space-y-3 pt-4 border-t border-[#E8EDF3]">
          <div className="flex items-center gap-2 text-sm font-semibold text-[#172B4D]">
            <BellRing className="h-4 w-4 text-[#2583E9]" />
            <span>Kênh Nhận Cảnh Báo Tự Động (Notification Channels)</span>
          </div>
          <div className="p-3.5 rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] flex items-center justify-between">
            <div className="space-y-0.5">
              <div className="flex items-center gap-2 text-sm font-medium text-[#172B4D]">
                <Mail className="h-4 w-4 text-[#667085]" />
                <span>Gửi thông báo qua Email</span>
              </div>
              <p className="text-xs text-[#667085]">
                Gửi email trực tiếp đến chủ sở hữu Workspace khi phát hiện các cảnh báo mức độ Critical.
              </p>
            </div>
            <input
              type="checkbox"
              id="email_notif"
              checked={rules.email_notifications_enabled}
              onChange={(e) => setRules({ ...rules, email_notifications_enabled: e.target.checked })}
              className="h-4 w-4 rounded border-[#E8EDF3] accent-[#2583E9] cursor-pointer"
            />
          </div>
        </div>
      </CardContent>

      <CardFooter className="flex flex-wrap items-center justify-between gap-3">
        <Button
          variant="outline"
          size="sm"
          onClick={handleManualTrigger}
          disabled={triggering || saving}
          className="text-xs"
        >
          {triggering ? (
            <Loader2 className="h-3.5 w-3.5 animate-spin mr-1.5" />
          ) : (
            <RefreshCw className="h-3.5 w-3.5 mr-1.5" />
          )}
          Chạy Đồng Bộ Ngay
        </Button>

        <Button
          size="sm"
          onClick={handleSave}
          disabled={saving || triggering}
          className="text-xs px-4"
        >
          {saving ? (
            <Loader2 className="h-3.5 w-3.5 animate-spin mr-1.5" />
          ) : (
            <CheckCircle2 className="h-3.5 w-3.5 mr-1.5" />
          )}
          Lưu Cấu Hình
        </Button>
      </CardFooter>
    </Card>
  );
}
