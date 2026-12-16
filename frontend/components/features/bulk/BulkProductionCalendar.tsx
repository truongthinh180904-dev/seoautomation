'use client';

import React, { useState, useEffect, useMemo } from 'react';
import {
  Calendar as CalendarIcon,
  ChevronLeft,
  ChevronRight,
  Clock,
  Sparkles,
  Layers,
  CheckCircle2,
  AlertCircle,
  Play,
  Sliders,
  Filter,
  ArrowRight,
  FileText,
  Crown,
  Share2,
  RefreshCw,
  FolderTree,
  Send,
  Zap,
  Plus,
  Pencil,
  Trash2,
  X,
  Check,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { toast } from 'sonner';
import { get, post } from '@/lib/api/client';
import { cn } from '@/lib/utils';

export interface CampaignOption {
  id: number;
  name: string;
  status?: string;
  keywords_count?: number;
  articles_count?: number;
  settings?: any;
}

export interface KeywordItem {
  id: number;
  keyword: string;
  search_volume?: number;
  difficulty?: number;
  status: string;
  priority?: number;
  funnel_stage?: string;
  scheduled_at?: string | null;
  article_id?: number | null;
  topic_cluster_id?: number | null;
  topic_cluster?: {
    id: number;
    topic: string;
  };
}

interface BulkProductionCalendarProps {
  onStartFlowWithCampaign?: (campaign: CampaignOption, totalToProduce: number) => void;
}

export function BulkProductionCalendar({ onStartFlowWithCampaign }: BulkProductionCalendarProps) {
  // Campaign & Data states
  const [campaigns, setCampaigns] = useState<CampaignOption[]>([]);
  const [selectedCampaignId, setSelectedCampaignId] = useState<number | null>(null);
  const [isLoadingCampaigns, setIsLoadingCampaigns] = useState(true);

  const [keywords, setKeywords] = useState<KeywordItem[]>([]);
  const [isLoadingKeywords, setIsLoadingKeywords] = useState(false);
  const [isScheduling, setIsScheduling] = useState(false);
  const [isStartingCampaign, setIsStartingCampaign] = useState(false);

  // Cadence configuration
  const [cadenceMode, setCadenceMode] = useState<'1_week' | '1_month' | 'custom'>('1_month');
  const [articlesPerDay, setArticlesPerDay] = useState<number>(3);
  const [startDateStr, setStartDateStr] = useState<string>(
    new Date().toISOString().split('T')[0]
  );
  const [prioritizePillars, setPrioritizePillars] = useState<boolean>(true);
  const [skipExistingArticles, setSkipExistingArticles] = useState<boolean>(true);

  // Calendar View State
  const [currentCalendarDate, setCurrentCalendarDate] = useState<Date>(new Date());

  // Edit Scheduled Item Modal State
  const [isEditDialogOpen, setIsEditDialogOpen] = useState(false);
  const [editingItem, setEditingItem] = useState<{
    id: number;
    keyword: string;
    topic: string;
    date: string;
    time: string;
    isPillar: boolean;
    status: string;
  } | null>(null);

  // Add Item to Day Modal State
  const [isAddDialogOpen, setIsAddDialogOpen] = useState(false);
  const [targetAddDate, setTargetAddDate] = useState<string>('');
  const [newKeywordText, setNewKeywordText] = useState('');
  const [newTopicText, setNewTopicText] = useState('Nha khoa Thẩm mỹ');
  const [newTimeText, setNewTimeText] = useState('09:00');
  const [newWriteTimeText, setNewWriteTimeText] = useState('08:30');
  const [editWriteTimeText, setEditWriteTimeText] = useState('08:30');
  const [newIsPillar, setNewIsPillar] = useState(false);

  // Load campaigns
  useEffect(() => {
    setIsLoadingCampaigns(true);
    get<{ data: CampaignOption[] }>('/campaigns', { per_page: 50 })
      .then((res) => {
        if (res?.data && res.data.length > 0) {
          setCampaigns(res.data);
          setSelectedCampaignId(res.data[0].id);
        }
      })
      .catch(() => {
        const mock: CampaignOption = {
          id: 1,
          name: 'Chiến dịch Nha khoa Thẩm mỹ Silo 2026',
          status: 'active',
          keywords_count: 24,
          articles_count: 6,
        };
        setCampaigns([mock]);
        setSelectedCampaignId(1);
      })
      .finally(() => {
        setIsLoadingCampaigns(false);
      });
  }, []);

  // Load keywords when selected campaign changes
  useEffect(() => {
    if (!selectedCampaignId) return;
    setIsLoadingKeywords(true);

    get<{ data: KeywordItem[] }>('/keywords', {
      campaign_id: selectedCampaignId,
      per_page: 100,
    })
      .then((res) => {
        if (res?.data && res.data.length > 0) {
          setKeywords(res.data);
        } else {
          setKeywords(generateMockSiloKeywords());
        }
      })
      .catch(() => {
        setKeywords(generateMockSiloKeywords());
      })
      .finally(() => {
        setIsLoadingKeywords(false);
      });
  }, [selectedCampaignId]);

  function generateMockSiloKeywords(): KeywordItem[] {
    const list = [
      { id: 101, keyword: 'Trồng răng Implant toàn hàm All-on-4', isPillar: true, topic: 'Trồng răng Implant', status: 'completed', article_id: 12 },
      { id: 102, keyword: 'Giá trồng răng Implant đơn lẻ bao nhiêu tiền', isPillar: false, topic: 'Trồng răng Implant', status: 'pending', article_id: null },
      { id: 103, keyword: 'Cấy ghép Implant có đau và nguy hiểm không', isPillar: false, topic: 'Trồng răng Implant', status: 'pending', article_id: null },
      { id: 104, keyword: 'Quy trình cấy ghép Implant chuẩn y khoa', isPillar: false, topic: 'Trồng răng Implant', status: 'pending', article_id: null },
      { id: 105, keyword: 'Niềng răng trong suốt Invisalign giá bao nhiêu', isPillar: true, topic: 'Niềng răng Thẩm mỹ', status: 'completed', article_id: 15 },
      { id: 106, keyword: 'So sánh niềng răng mắc cài và khay trong suốt', isPillar: false, topic: 'Niềng răng Thẩm mỹ', status: 'pending', article_id: null },
      { id: 107, keyword: 'Thời gian niềng răng trong suốt mất bao lâu', isPillar: false, topic: 'Niềng răng Thẩm mỹ', status: 'pending', article_id: null },
      { id: 108, keyword: 'Độ tuổi thích hợp nhất để niềng răng chỉnh nha', isPillar: false, topic: 'Niềng răng Thẩm mỹ', status: 'pending', article_id: null },
      { id: 109, keyword: 'Bọc răng sứ thẩm mỹ loại nào tốt nhất hiện nay', isPillar: true, topic: 'Bọc răng sứ', status: 'pending', article_id: null },
      { id: 110, keyword: 'Dán sứ Veneer không mài răng có bền không', isPillar: false, topic: 'Bọc răng sứ', status: 'pending', article_id: null },
      { id: 111, keyword: 'Cách chăm sóc răng sứ sau khi bọc thẩm mỹ', isPillar: false, topic: 'Bọc răng sứ', status: 'pending', article_id: null },
      { id: 112, keyword: 'Tẩy trắng răng bằng laser có hại men răng không', isPillar: false, topic: 'Nha khoa Tổng quát', status: 'pending', article_id: null },
    ];

    const today = new Date();
    return list.map((item, idx) => {
      const dayOffset = Math.floor(idx / 2);
      const d = new Date(today);
      d.setDate(d.getDate() + dayOffset);
      const hour = idx % 2 === 0 ? '09:00' : '15:00';
      return {
        id: item.id,
        keyword: item.keyword,
        status: item.status,
        priority: item.isPillar ? 10 : 5,
        scheduled_at: `${d.toISOString().split('T')[0]}T${hour}:00`,
        article_id: item.article_id,
        topic_cluster_id: idx < 4 ? 1 : idx < 8 ? 2 : 3,
        topic_cluster: { id: 1, topic: item.topic },
      };
    });
  }

  // Statistics
  const totalKeywords = keywords.length;
  const writtenKeywords = keywords.filter((k) => k.article_id !== null || k.status === 'completed');
  const pendingKeywords = keywords.filter((k) => k.article_id === null && k.status !== 'completed');
  const selectedCampaign = campaigns.find((c) => c.id === selectedCampaignId);

  // Auto Schedule Cadence
  const handleScheduleCadence = async () => {
    if (!selectedCampaignId) return;

    setIsScheduling(true);
    try {
      const res = await post<{ success: boolean; message: string; data: any }>(
        `/campaigns/${selectedCampaignId}/schedule-keywords`,
        {
          articles_per_day: articlesPerDay,
          start_date: startDateStr,
          publish_hours: [9, 14, 16, 20],
          prioritize_pillars: prioritizePillars,
        }
      );

      toast.success(res?.message || 'Đã phân bổ lịch sản xuất bài viết thành công!');

      const eligibleKeywords = skipExistingArticles ? pendingKeywords : keywords;
      const sorted = [...eligibleKeywords].sort((a, b) => {
        if (prioritizePillars) {
          return (b.priority || 0) - (a.priority || 0);
        }
        return a.id - b.id;
      });

      const hours = ['09:00', '14:00', '16:00', '20:00'];
      const updated = keywords.map((k) => {
        const idx = sorted.findIndex((s) => s.id === k.id);
        if (idx !== -1) {
          const dayOffset = Math.floor(idx / articlesPerDay);
          const start = new Date(startDateStr);
          start.setDate(start.getDate() + dayOffset);
          const hour = hours[idx % hours.length];
          return {
            ...k,
            scheduled_at: `${start.toISOString().split('T')[0]}T${hour}:00`,
          };
        }
        return k;
      });

      setKeywords(updated);
    } catch {
      const eligible = skipExistingArticles ? pendingKeywords : keywords;
      const hours = ['09:00', '14:00', '16:00', '20:00'];
      const updated = keywords.map((k) => {
        const idx = eligible.findIndex((s) => s.id === k.id);
        if (idx !== -1) {
          const dayOffset = Math.floor(idx / articlesPerDay);
          const start = new Date(startDateStr);
          start.setDate(start.getDate() + dayOffset);
          const hour = hours[idx % hours.length];
          return {
            ...k,
            scheduled_at: `${start.toISOString().split('T')[0]}T${hour}:00`,
          };
        }
        return k;
      });
      setKeywords(updated);
      toast.success(`Đã tự động phân chia ${eligible.length} từ khóa (mỗi ngày ${articlesPerDay} bài).`);
    } finally {
      setIsScheduling(false);
    }
  };

  // Kích hoạt Chiến dịch chạy tự động theo lịch (Auto Scheduler Cadence)
  const handleStartCampaignScheduler = async () => {
    if (!selectedCampaignId) {
      toast.error('Vui lòng chọn Chiến dịch.');
      return;
    }

    setIsStartingCampaign(true);
    try {
      const res = await post<{ success: boolean; message: string; data?: any }>(
        `/campaigns/${selectedCampaignId}/start`,
        {}
      );
      toast.success(res?.message || 'Đã kích hoạt chiến dịch! Hệ thống sẽ tự động viết bài theo đúng lịch trình.');
      setCampaigns((prev) =>
        prev.map((c) => (c.id === selectedCampaignId ? { ...c, status: 'processing' } : c))
      );
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Không thể kích hoạt chiến dịch';
      toast.error(msg);
    } finally {
      setIsStartingCampaign(false);
    }
  };

  // Open Edit Item Dialog
  const handleOpenEdit = (item: KeywordItem) => {
    const dateStr = item.scheduled_at ? item.scheduled_at.split('T')[0] : new Date().toISOString().split('T')[0];
    const timeStr = item.scheduled_at ? item.scheduled_at.split('T')[1]?.slice(0, 5) || '09:00' : '09:00';

    setEditingItem({
      id: item.id,
      keyword: item.keyword,
      topic: item.topic_cluster?.topic || 'Silo Topic',
      date: dateStr,
      time: timeStr,
      isPillar: (item.priority || 0) >= 10,
      status: item.status,
    });
    setIsEditDialogOpen(true);
  };

  // Save changes from Edit Dialog
  const handleSaveEdit = () => {
    if (!editingItem) return;

    setKeywords((prev) =>
      prev.map((k) => {
        if (k.id === editingItem.id) {
          return {
            ...k,
            keyword: editingItem.keyword,
            priority: editingItem.isPillar ? 10 : 5,
            status: editingItem.status,
            scheduled_at: `${editingItem.date}T${editingItem.time}:00`,
            topic_cluster: {
              id: k.topic_cluster_id || 1,
              topic: editingItem.topic,
            },
          };
        }
        return k;
      })
    );

    setIsEditDialogOpen(false);
    toast.success(`Đã cập nhật bài viết: "${editingItem.keyword}"`);
  };

  // Unschedule an item
  const handleUnschedule = () => {
    if (!editingItem) return;

    setKeywords((prev) =>
      prev.map((k) => (k.id === editingItem.id ? { ...k, scheduled_at: null } : k))
    );
    setIsEditDialogOpen(false);
    toast.info('Đã gỡ bài viết khỏi lịch sản xuất.');
  };

  // Open Add Dialog for a specific date
  const handleOpenAdd = (dateKey: string) => {
    setTargetAddDate(dateKey);
    setNewKeywordText('');
    setNewTopicText('Nha khoa Thẩm mỹ');
    setNewTimeText('09:00');
    setNewIsPillar(false);
    setIsAddDialogOpen(true);
  };

  // Confirm Add new keyword to day
  const handleConfirmAdd = () => {
    if (!newKeywordText.trim()) {
      toast.error('Vui lòng nhập từ khóa bài viết.');
      return;
    }

    const newId = Date.now();
    const newItem: KeywordItem = {
      id: newId,
      keyword: newKeywordText.trim(),
      status: 'pending',
      priority: newIsPillar ? 10 : 5,
      scheduled_at: `${targetAddDate}T${newTimeText}:00`,
      article_id: null,
      topic_cluster: {
        id: 1,
        topic: newTopicText.trim() || 'Silo Topic',
      },
    };

    setKeywords((prev) => [...prev, newItem]);
    setIsAddDialogOpen(false);
    toast.success(`Đã thêm "${newItem.keyword}" vào ngày ${targetAddDate}!`);
  };

  // Group keywords by date
  const scheduledByDate = useMemo(() => {
    const map: Record<string, KeywordItem[]> = {};
    keywords.forEach((k) => {
      if (k.scheduled_at) {
        const dateKey = k.scheduled_at.split('T')[0];
        if (!map[dateKey]) map[dateKey] = [];
        map[dateKey].push(k);
      }
    });
    return map;
  }, [keywords]);

  // Calendar days calculation
  const calendarDays = useMemo(() => {
    const year = currentCalendarDate.getFullYear();
    const month = currentCalendarDate.getMonth();

    const firstDayOfMonth = new Date(year, month, 1);
    const lastDayOfMonth = new Date(year, month + 1, 0);

    let startDayOfWeek = firstDayOfMonth.getDay();
    startDayOfWeek = startDayOfWeek === 0 ? 6 : startDayOfWeek - 1;

    const days: Array<{
      date: Date;
      dateKey: string;
      isCurrentMonth: boolean;
      isToday: boolean;
    }> = [];

    for (let i = startDayOfWeek; i > 0; i--) {
      const d = new Date(year, month, 1 - i);
      const dateKey = d.toISOString().split('T')[0];
      days.push({
        date: d,
        dateKey,
        isCurrentMonth: false,
        isToday: dateKey === new Date().toISOString().split('T')[0],
      });
    }

    for (let i = 1; i <= lastDayOfMonth.getDate(); i++) {
      const d = new Date(year, month, i);
      const dateKey = d.toISOString().split('T')[0];
      days.push({
        date: d,
        dateKey,
        isCurrentMonth: true,
        isToday: dateKey === new Date().toISOString().split('T')[0],
      });
    }

    const remaining = (7 - (days.length % 7)) % 7;
    for (let i = 1; i <= remaining; i++) {
      const d = new Date(year, month + 1, i);
      const dateKey = d.toISOString().split('T')[0];
      days.push({
        date: d,
        dateKey,
        isCurrentMonth: false,
        isToday: dateKey === new Date().toISOString().split('T')[0],
      });
    }

    return days;
  }, [currentCalendarDate]);

  const handlePrevMonth = () => {
    setCurrentCalendarDate(new Date(currentCalendarDate.getFullYear(), currentCalendarDate.getMonth() - 1, 1));
  };

  const handleNextMonth = () => {
    setCurrentCalendarDate(new Date(currentCalendarDate.getFullYear(), currentCalendarDate.getMonth() + 1, 1));
  };

  const handleToday = () => {
    setCurrentCalendarDate(new Date());
  };

  return (
    <div className="space-y-6">
      {/* Header & Campaign Selector */}
      <div className="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 bg-white p-5 rounded-3xl border border-slate-100 shadow-xs">
        <div>
          <div className="flex items-center gap-2">
            <div className="flex h-8 w-8 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
              <CalendarIcon className="h-4 w-4" />
            </div>
            <h2 className="text-lg font-semibold text-slate-800 tracking-tight">
              Lịch Sản Xuất Hàng Loạt (Silo Cadence)
            </h2>
          </div>
          <p className="text-xs text-slate-500 mt-1">
            Import Chiến dịch SEO, tùy chỉnh sửa nội dung từng ngày, phân chia lịch đăng và tránh trùng lặp.
          </p>
        </div>

        {/* Campaign Importer Dropdown */}
        <div className="flex flex-wrap items-center gap-2.5 w-full lg:w-auto">
          <span className="text-xs font-medium text-slate-500 shrink-0">Chiến dịch:</span>
          <select
            value={selectedCampaignId || ''}
            onChange={(e) => setSelectedCampaignId(Number(e.target.value))}
            className="h-9 w-full sm:w-72 rounded-xl border border-slate-200 bg-slate-50/70 px-3 text-xs font-semibold text-slate-700 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20"
          >
            {campaigns.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name} ({c.keywords_count || 0} từ khóa)
              </option>
            ))}
          </select>
          {selectedCampaign && (
            <Badge
              variant="outline"
              className={cn(
                'text-[11px] font-semibold px-2 py-0.5 rounded-lg shrink-0',
                selectedCampaign.status === 'processing'
                  ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                  : 'bg-slate-50 text-slate-600 border-slate-200'
              )}
            >
              {selectedCampaign.status === 'processing' ? '● Đang tự động chạy' : '○ Chờ kích hoạt'}
            </Badge>
          )}
        </div>
      </div>

      {/* Campaign Silo Summary Cards */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div className="rounded-2xl border border-slate-100 bg-white p-4 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-slate-500">Tổng từ khóa Silo</span>
            <FolderTree className="h-4 w-4 text-slate-400" />
          </div>
          <p className="text-xl font-bold text-slate-800 mt-2">{totalKeywords}</p>
          <span className="text-[11px] text-slate-400">Gồm Pillar &amp; Clusters</span>
        </div>

        <div className="rounded-2xl border border-emerald-100 bg-emerald-50/40 p-4 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-emerald-800">Đã tạo bài viết</span>
            <CheckCircle2 className="h-4 w-4 text-emerald-600" />
          </div>
          <p className="text-xl font-bold text-emerald-700 mt-2">{writtenKeywords.length}</p>
          <span className="text-[11px] text-emerald-600 font-medium">Bảo lưu, không lặp lại</span>
        </div>

        <div className="rounded-2xl border border-sky-100 bg-sky-50/40 p-4 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-sky-800">Cần sản xuất</span>
            <Sparkles className="h-4 w-4 text-sky-600" />
          </div>
          <p className="text-xl font-bold text-sky-700 mt-2">{pendingKeywords.length}</p>
          <span className="text-[11px] text-sky-600 font-medium">Sắp xếp lên lịch</span>
        </div>

        <div className="rounded-2xl border border-purple-100 bg-purple-50/40 p-4 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-purple-800">Ước tính hoàn thành</span>
            <Clock className="h-4 w-4 text-purple-600" />
          </div>
          <p className="text-xl font-bold text-purple-700 mt-2">
            {Math.max(1, Math.ceil(pendingKeywords.length / (articlesPerDay || 1)))}{' '}
            <span className="text-xs font-normal text-slate-500">ngày</span>
          </p>
          <span className="text-[11px] text-purple-600 font-medium">{articlesPerDay} bài / ngày</span>
        </div>
      </div>

      {/* Cadence Planner & Distribution Controls */}
      <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs space-y-4">
        <div className="flex items-center justify-between border-b border-slate-100 pb-3">
          <div className="flex items-center gap-2">
            <Sliders className="h-4 w-4 text-blue-600" />
            <h3 className="text-sm font-semibold text-slate-800">Cấu hình phân bổ lịch tự động</h3>
          </div>
          <Badge variant="outline" className="text-xs font-medium text-slate-500">
            Tự động chia đều theo ngày
          </Badge>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-4 gap-4 items-center">
          {/* Chu kỳ */}
          <div>
            <label className="mb-1.5 block text-xs font-medium text-slate-600">Chu kỳ sản xuất</label>
            <div className="flex rounded-xl border border-slate-200 bg-slate-50 p-1">
              {(
                [
                  ['1_week', '1 Tuần (7 ngày)'],
                  ['1_month', '1 Tháng (30 ngày)'],
                ] as const
              ).map(([val, label]) => (
                <button
                  key={val}
                  type="button"
                  onClick={() => {
                    setCadenceMode(val);
                    const days = val === '1_week' ? 7 : 30;
                    setArticlesPerDay(Math.max(1, Math.ceil(pendingKeywords.length / days)));
                  }}
                  className={cn(
                    'flex-1 rounded-lg py-1.5 text-xs font-medium transition-all text-center',
                    cadenceMode === val ? 'bg-white text-slate-800 shadow-2xs font-semibold' : 'text-slate-500 hover:text-slate-700'
                  )}
                >
                  {label}
                </button>
              ))}
            </div>
          </div>

          {/* Số bài mỗi ngày */}
          <div>
            <div className="flex justify-between items-center mb-1.5">
              <label className="text-xs font-medium text-slate-600">Số bài mỗi ngày</label>
              <span className="text-xs font-bold text-blue-600 font-mono">{articlesPerDay} bài / ngày</span>
            </div>
            <input
              type="range"
              min={1}
              max={10}
              step={1}
              value={articlesPerDay}
              onChange={(e) => setArticlesPerDay(Number(e.target.value))}
              className="w-full accent-blue-600"
            />
            <div className="flex justify-between text-[10px] text-slate-400 mt-0.5">
              <span>1 bài</span>
              <span>5 bài</span>
              <span>10 bài</span>
            </div>
          </div>

          {/* Ngày bắt đầu */}
          <div>
            <label className="mb-1.5 block text-xs font-medium text-slate-600">Ngày bắt đầu đăng</label>
            <input
              type="date"
              value={startDateStr}
              onChange={(e) => setStartDateStr(e.target.value)}
              className="h-9 w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 text-xs font-medium text-slate-700 focus:bg-white focus:outline-none"
            />
          </div>

          {/* Action Button */}
          <div className="pt-2">
            <Button
              type="button"
              disabled={isScheduling}
              onClick={handleScheduleCadence}
              className="w-full h-10 gap-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-semibold shadow-sm transition-all"
            >
              {isScheduling ? <RefreshCw className="h-4 w-4 animate-spin" /> : <Zap className="h-4 w-4" />}
              {isScheduling ? 'Đang phân chia...' : 'Tự động Phân bổ Lịch'}
            </Button>
          </div>
        </div>

        {/* Tùy chọn thông minh */}
        <div className="flex flex-wrap items-center gap-5 pt-1 text-xs text-slate-600 border-t border-slate-50">
          <label className="flex items-center gap-2 cursor-pointer select-none">
            <input
              type="checkbox"
              checked={prioritizePillars}
              onChange={(e) => setPrioritizePillars(e.target.checked)}
              className="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
            />
            <span>
              Ưu tiên bài <strong className="text-slate-800 font-semibold">Pillar (Trụ cột)</strong> sản xuất trước
            </span>
          </label>

          <label className="flex items-center gap-2 cursor-pointer select-none">
            <input
              type="checkbox"
              checked={skipExistingArticles}
              onChange={(e) => setSkipExistingArticles(e.target.checked)}
              className="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
            />
            <span>
              Bỏ qua các từ khóa <strong className="text-slate-800 font-semibold">đã có bài viết</strong> (tránh trùng lặp)
            </span>
          </label>

          <div className="ml-auto flex items-center gap-2">
            <Button
              type="button"
              disabled={isStartingCampaign}
              onClick={handleStartCampaignScheduler}
              className="gap-1.5 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white text-xs font-bold px-3.5 py-1.5 rounded-xl shadow-xs"
              title="Kích hoạt chiến dịch để hệ thống tự động viết bài theo đúng ngày giờ đã xếp"
            >
              {isStartingCampaign ? (
                <RefreshCw className="h-3.5 w-3.5 animate-spin" />
              ) : (
                <Play className="h-3.5 w-3.5 fill-white text-white" />
              )}
              {selectedCampaign?.status === 'processing'
                ? 'Đang Chạy Tự Động Theo Lịch'
                : 'Kích Hoạt Tự Động Viết Bài Theo Lịch'}
            </Button>

            {onStartFlowWithCampaign && (
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => selectedCampaign && onStartFlowWithCampaign(selectedCampaign, pendingKeywords.length || totalKeywords)}
                className="gap-1.5 border-slate-200 bg-white text-slate-700 hover:bg-slate-50 text-xs font-semibold rounded-xl"
              >
                <Zap className="h-3.5 w-3.5 text-blue-600" />
                Chạy Flow Real-Time
              </Button>
            )}
          </div>
        </div>
      </div>

      {/* Calendar Grid View */}
      <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs">
        {/* Calendar Nav */}
        <div className="flex items-center justify-between mb-4">
          <div className="flex items-center gap-3">
            <h3 className="text-base font-semibold text-slate-800">
              Tháng {currentCalendarDate.getMonth() + 1}, {currentCalendarDate.getFullYear()}
            </h3>
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={handleToday}
              className="h-7 px-2.5 text-xs text-slate-600"
            >
              Hôm nay
            </Button>
            <span className="text-xs text-slate-400 italic hidden sm:inline">
              (Bấm vào bất kỳ bài viết nào để tùy chỉnh ngày, giờ hoặc cụm chủ đề)
            </span>
          </div>

          <div className="flex items-center gap-1.5">
            <Button
              type="button"
              variant="ghost"
              size="icon"
              onClick={handlePrevMonth}
              className="h-8 w-8 rounded-lg"
            >
              <ChevronLeft className="h-4 w-4 text-slate-600" />
            </Button>
            <Button
              type="button"
              variant="ghost"
              size="icon"
              onClick={handleNextMonth}
              className="h-8 w-8 rounded-lg"
            >
              <ChevronRight className="h-4 w-4 text-slate-600" />
            </Button>
          </div>
        </div>

        {/* Days Header */}
        <div className="grid grid-cols-7 gap-1 text-center text-xs font-semibold text-slate-400 mb-2">
          <span>Thứ 2</span>
          <span>Thứ 3</span>
          <span>Thứ 4</span>
          <span>Thứ 5</span>
          <span>Thứ 6</span>
          <span className="text-blue-500">Thứ 7</span>
          <span className="text-rose-500">Chủ nhật</span>
        </div>

        {/* Calendar Grid */}
        <div className="grid grid-cols-7 gap-1.5">
          {calendarDays.map((day) => {
            const scheduledItems = scheduledByDate[day.dateKey] || [];
            const hasItems = scheduledItems.length > 0;

            return (
              <div
                key={day.dateKey}
                className={cn(
                  'min-h-[125px] rounded-2xl border p-2 flex flex-col justify-between transition-all group/day',
                  day.isCurrentMonth
                    ? 'bg-slate-50/60 border-slate-100 hover:border-slate-200 hover:bg-slate-50/90'
                    : 'bg-slate-50/20 border-transparent opacity-40',
                  day.isToday && 'ring-2 ring-blue-500/40 bg-blue-50/20 border-blue-200'
                )}
              >
                <div>
                  {/* Day Header */}
                  <div className="flex items-center justify-between mb-1.5">
                    <span
                      className={cn(
                        'text-xs font-semibold',
                        day.isToday
                          ? 'flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-white'
                          : day.isCurrentMonth
                          ? 'text-slate-700'
                          : 'text-slate-400'
                      )}
                    >
                      {day.date.getDate()}
                    </span>

                    <div className="flex items-center gap-1">
                      {hasItems && (
                        <span className="text-[10px] font-semibold text-blue-600 bg-blue-50 px-1.5 py-0.2 rounded-md">
                          {scheduledItems.length} bài
                        </span>
                      )}
                      {day.isCurrentMonth && (
                        <button
                          type="button"
                          onClick={() => handleOpenAdd(day.dateKey)}
                          className="opacity-0 group-hover/day:opacity-100 transition-opacity p-0.5 rounded text-slate-400 hover:text-blue-600 hover:bg-blue-50"
                          title="Thêm bài viết vào ngày này"
                        >
                          <Plus className="h-3 w-3" />
                        </button>
                      )}
                    </div>
                  </div>

                  {/* Scheduled Articles List */}
                  <div className="space-y-1 overflow-y-auto max-h-24">
                    {scheduledItems.slice(0, 3).map((item) => {
                      const isCompleted = item.article_id !== null || item.status === 'completed';
                      const isPillar = (item.priority || 0) >= 10;

                      return (
                        <div
                          key={item.id}
                          onClick={() => handleOpenEdit(item)}
                          className={cn(
                            'p-1.5 rounded-lg border text-[11px] leading-snug transition-all group relative cursor-pointer hover:shadow-xs',
                            isCompleted
                              ? 'bg-emerald-50/80 border-emerald-200 text-emerald-900'
                              : 'bg-white border-slate-200/80 text-slate-800 hover:border-blue-400'
                          )}
                          title="Bấm để chỉnh sửa chi tiết bài viết này"
                        >
                          <div className="flex items-center justify-between gap-1">
                            <div className="flex items-center gap-1 min-w-0">
                              {isPillar ? (
                                <span title="Bài Trụ cột (Pillar)">
                                  <Crown className="h-3 w-3 text-amber-500 shrink-0" />
                                </span>
                              ) : (
                                <span className="h-1.5 w-1.5 rounded-full bg-blue-500 shrink-0" />
                              )}
                              <p className="truncate font-medium">{item.keyword}</p>
                            </div>
                            <Pencil className="h-2.5 w-2.5 text-slate-300 opacity-0 group-hover:opacity-100 shrink-0" />
                          </div>

                          <div className="flex items-center justify-between text-[9px] text-slate-400 mt-0.5">
                            <span className="truncate">{item.topic_cluster?.topic || 'Cluster'}</span>
                            {isCompleted ? (
                              <span className="text-emerald-600 font-semibold">Đã có bài</span>
                            ) : (
                              <span className="text-sky-600 font-mono">
                                {item.scheduled_at ? item.scheduled_at.split('T')[1]?.slice(0, 5) : '09:00'}
                              </span>
                            )}
                          </div>
                        </div>
                      );
                    })}
                    {scheduledItems.length > 3 && (
                      <p className="text-[10px] text-center text-slate-400 font-medium">
                        +{scheduledItems.length - 3} bài khác...
                      </p>
                    )}
                  </div>
                </div>

                {/* Day Footer Add Button */}
                {day.isCurrentMonth && scheduledItems.length === 0 && (
                  <button
                    type="button"
                    onClick={() => handleOpenAdd(day.dateKey)}
                    className="w-full mt-1 py-1 text-[10px] text-slate-400 hover:text-blue-600 hover:bg-blue-50/60 rounded-md transition-colors text-center"
                  >
                    + Thêm bài
                  </button>
                )}
              </div>
            );
          })}
        </div>
      </div>

      {/* MODAL 1: CHỈNH SỬA BÀI VIẾT ĐÃ LÊN LỊCH */}
      <Dialog open={isEditDialogOpen} onOpenChange={setIsEditDialogOpen}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2 text-base font-semibold text-slate-800">
              <Pencil className="h-4 w-4 text-blue-600" />
              Tùy Chỉnh Nội Dung Bài Viết Đã Lên Lịch
            </DialogTitle>
            <DialogDescription className="text-xs text-slate-500">
              Thay đổi từ khóa, ngày đăng, khung giờ hoặc cấp độ ưu tiên Silo.
            </DialogDescription>
          </DialogHeader>

          {editingItem && (
            <div className="space-y-3.5 py-2">
              <div>
                <label className="mb-1 block text-xs font-medium text-slate-700">Từ khóa bài viết</label>
                <Input
                  value={editingItem.keyword}
                  onChange={(e) => setEditingItem({ ...editingItem, keyword: e.target.value })}
                  className="h-9 text-xs"
                />
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-slate-700">Cụm chủ đề Silo</label>
                <Input
                  value={editingItem.topic}
                  onChange={(e) => setEditingItem({ ...editingItem, topic: e.target.value })}
                  className="h-9 text-xs"
                />
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label className="mb-1 block text-xs font-medium text-slate-700">Ngày xuất bản</label>
                  <input
                    type="date"
                    value={editingItem.date}
                    onChange={(e) => setEditingItem({ ...editingItem, date: e.target.value })}
                    className="h-9 w-full rounded-[5px] border border-[#9FD7F9] px-3 text-xs"
                  />
                </div>

                <div>
                  <label className="mb-1 block text-xs font-medium text-slate-700">Giờ viết bài AI</label>
                  <input
                    type="time"
                    value={editWriteTimeText}
                    onChange={(e) => setEditWriteTimeText(e.target.value)}
                    className="h-9 w-full rounded-[5px] border border-[#9FD7F9] px-3 text-xs"
                  />
                </div>

                <div>
                  <label className="mb-1 block text-xs font-medium text-slate-700">Giờ đăng bài</label>
                  <input
                    type="time"
                    value={editingItem.time}
                    onChange={(e) => setEditingItem({ ...editingItem, time: e.target.value })}
                    className="h-9 w-full rounded-[5px] border border-[#9FD7F9] px-3 text-xs"
                  />
                </div>
              </div>

              <div className="flex items-center justify-between pt-1">
                <label className="flex items-center gap-2 cursor-pointer select-none text-xs text-slate-700">
                  <input
                    type="checkbox"
                    checked={editingItem.isPillar}
                    onChange={(e) => setEditingItem({ ...editingItem, isPillar: e.target.checked })}
                    className="h-4 w-4 rounded border-slate-300 text-amber-500"
                  />
                  <span className="flex items-center gap-1">
                    <Crown className="h-3.5 w-3.5 text-amber-500" />
                    Đặt làm bài <strong className="font-semibold text-slate-800">Trụ cột (Pillar)</strong>
                  </span>
                </label>

                <select
                  value={editingItem.status}
                  onChange={(e) => setEditingItem({ ...editingItem, status: e.target.value })}
                  className="h-7 rounded-lg border border-slate-200 px-2 text-[11px] font-medium"
                >
                  <option value="pending">Chờ sản xuất</option>
                  <option value="processing">Đang tạo AI</option>
                  <option value="completed">Đã có bài viết</option>
                </select>
              </div>
            </div>
          )}

          <DialogFooter className="flex items-center justify-between sm:justify-between pt-2">
            <Button
              type="button"
              variant="ghost"
              size="sm"
              onClick={handleUnschedule}
              className="gap-1.5 text-xs text-rose-600 hover:bg-rose-50 hover:text-rose-700"
            >
              <Trash2 className="h-3.5 w-3.5" /> Gỡ khỏi lịch
            </Button>

            <div className="flex gap-2">
              <Button type="button" variant="outline" size="sm" onClick={() => setIsEditDialogOpen(false)} className="text-xs">
                Hủy
              </Button>
              <Button type="button" size="sm" onClick={handleSaveEdit} className="gap-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">
                <Check className="h-3.5 w-3.5" /> Lưu thay đổi
              </Button>
            </div>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* MODAL 2: THÊM BÀI VIẾT VÀO NGÀY CỤ THỂ */}
      <Dialog open={isAddDialogOpen} onOpenChange={setIsAddDialogOpen}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2 text-base font-semibold text-slate-800">
              <Plus className="h-4 w-4 text-blue-600" />
              Thêm Bài Viết Vào Ngày {targetAddDate}
            </DialogTitle>
            <DialogDescription className="text-xs text-slate-500">
              Nhập từ khóa và chọn cụm chủ đề Silo để xếp lịch đăng cho ngày này.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-3.5 py-2">
            <div>
              <label className="mb-1 block text-xs font-medium text-slate-700">Từ khóa bài viết</label>
              <Input
                placeholder="VD: Chi phí nhổ răng khôn không đau 2026..."
                value={newKeywordText}
                onChange={(e) => setNewKeywordText(e.target.value)}
                className="h-9 text-xs"
                autoFocus
              />
            </div>

            <div>
              <label className="mb-1 block text-xs font-medium text-slate-700">Cụm chủ đề Silo</label>
              <Input
                value={newTopicText}
                onChange={(e) => setNewTopicText(e.target.value)}
                className="h-9 text-xs"
              />
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <div>
                <label className="mb-1 block text-xs font-medium text-slate-700">Ngày xuất bản</label>
                <input
                  type="date"
                  value={targetAddDate}
                  onChange={(e) => setTargetAddDate(e.target.value)}
                  className="h-9 w-full rounded-[5px] border border-[#9FD7F9] px-3 text-xs"
                />
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-slate-700">Giờ viết bài AI</label>
                <input
                  type="time"
                  value={newWriteTimeText}
                  onChange={(e) => setNewWriteTimeText(e.target.value)}
                  className="h-9 w-full rounded-[5px] border border-[#9FD7F9] px-3 text-xs"
                />
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-slate-700">Giờ đăng bài</label>
                <input
                  type="time"
                  value={newTimeText}
                  onChange={(e) => setNewTimeText(e.target.value)}
                  className="h-9 w-full rounded-[5px] border border-[#9FD7F9] px-3 text-xs"
                />
              </div>
            </div>

            <div className="pt-1">
              <label className="flex items-center gap-2 cursor-pointer select-none text-xs text-slate-700">
                <input
                  type="checkbox"
                  checked={newIsPillar}
                  onChange={(e) => setNewIsPillar(e.target.checked)}
                  className="h-4 w-4 rounded border-slate-300 text-amber-500"
                />
                <span className="flex items-center gap-1">
                  <Crown className="h-3.5 w-3.5 text-amber-500" />
                  Đặt làm bài <strong className="font-semibold text-slate-800">Trụ cột (Pillar)</strong>
                </span>
              </label>
            </div>
          </div>

          <DialogFooter className="gap-2 sm:gap-0">
            <Button type="button" variant="outline" size="sm" onClick={() => setIsAddDialogOpen(false)} className="text-xs">
              Hủy
            </Button>
            <Button type="button" size="sm" onClick={handleConfirmAdd} className="gap-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">
              <Check className="h-3.5 w-3.5" /> Thêm vào lịch
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
