'use client';

import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import api from '@/lib/api/client';
import { cn } from '@/lib/utils';
import { toast } from 'sonner';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
  CheckCircle2,
  Globe,
  Loader2,
  PlugZap,
  ShoppingBag,
  Trash2,
  Webhook,
  Layers,
  Ghost,
  Store,
  AlertCircle,
  Plus,
  Radio,
} from 'lucide-react';

export type PlatformKey =
  | 'wordpress'
  | 'wordpress_com'
  | 'ghost'
  | 'webflow'
  | 'webhook'
  | 'shopify'
  | 'haravan';

export interface PublishingChannelItem {
  id: number;
  platform: PlatformKey;
  name: string;
  site_url: string | null;
  masked_credentials: Record<string, string>;
  config: Record<string, unknown>;
  is_active: boolean;
  is_default: boolean;
  connection_status: 'connected' | 'disconnected' | 'error';
  last_connected_at: string | null;
  last_error: string | null;
}

interface CatalogPlatform {
  platform: PlatformKey;
  name: string;
  category: string;
  description: string;
  connected: boolean;
  connected_count: number;
  channels: PublishingChannelItem[];
}

type FilterGroup = 'all' | 'cms' | 'commerce' | 'webhook';

const PLATFORM_GROUP: Record<PlatformKey, Exclude<FilterGroup, 'all'>> = {
  wordpress: 'cms',
  wordpress_com: 'cms',
  ghost: 'cms',
  webflow: 'cms',
  shopify: 'commerce',
  haravan: 'commerce',
  webhook: 'webhook',
};

const DEFAULT_CATALOG: Omit<CatalogPlatform, 'connected' | 'connected_count' | 'channels'>[] = [
  {
    platform: 'wordpress',
    name: 'WordPress',
    category: 'CMS tự lưu trữ',
    description: 'Kết nối trang WordPress bằng REST API và mật khẩu ứng dụng.',
  },
  {
    platform: 'wordpress_com',
    name: 'WordPress.com',
    category: 'CMS đám mây',
    description: 'Kết nối blog WordPress.com bằng REST API và mã truy cập OAuth2.',
  },
  {
    platform: 'ghost',
    name: 'Ghost',
    category: 'CMS headless',
    description: 'Kết nối trang Ghost bằng Admin API và khóa API quản trị.',
  },
  {
    platform: 'webflow',
    name: 'Webflow',
    category: 'Trình xây dựng website',
    description: 'Kết nối trang Webflow bằng API token và ID Bộ sưu tập CMS.',
  },
  {
    platform: 'webhook',
    name: 'Trang web tùy chỉnh',
    category: 'Điểm cuối Webhook',
    description:
      'Gửi nội dung blog hoàn chỉnh đến điểm cuối CMS, route API hoặc hệ thống tự động hóa của bạn.',
  },
  {
    platform: 'shopify',
    name: 'Shopify',
    category: 'API content thương mại',
    description: 'Tạo bài blog trực tiếp qua Shopify Admin GraphQL API.',
  },
  {
    platform: 'haravan',
    name: 'Haravan',
    category: 'API content thương mại',
    description: 'Tạo bài blog trực tiếp qua Haravan Omni Content API.',
  },
];

const PLATFORM_STYLE: Record<
  PlatformKey,
  { icon: React.ComponentType<{ className?: string }>; bg: string; color: string }
> = {
  wordpress: { icon: Globe, bg: 'bg-[#EAF3FF]', color: 'text-[#2583E9]' },
  wordpress_com: { icon: Globe, bg: 'bg-[#2583E9]', color: 'text-white' },
  ghost: { icon: Ghost, bg: 'bg-[#172B4D]', color: 'text-white' },
  webflow: { icon: Layers, bg: 'bg-[#3895E8]', color: 'text-white' },
  webhook: { icon: Webhook, bg: 'bg-[#EAF3FF]', color: 'text-[#2583E9]' },
  shopify: { icon: ShoppingBag, bg: 'bg-[#16A36A]', color: 'text-white' },
  haravan: { icon: Store, bg: 'bg-[#1474D4]', color: 'text-white' },
};

interface FormState {
  name: string;
  site_url: string;
  username: string;
  app_password: string;
  access_token: string;
  admin_api_key: string;
  api_token: string;
  webhook_secret: string;
  collection_id: string;
  blog_id: string;
  default_status: 'draft' | 'publish';
}

const EMPTY_FORM: FormState = {
  name: '',
  site_url: '',
  username: '',
  app_password: '',
  access_token: '',
  admin_api_key: '',
  api_token: '',
  webhook_secret: '',
  collection_id: '',
  blog_id: '',
  default_status: 'draft',
};

export function MultiPlatformPublishersGrid() {
  const queryClient = useQueryClient();
  const [selectedPlatform, setSelectedPlatform] = useState<PlatformKey | null>(null);
  const [filterGroup, setFilterGroup] = useState<FilterGroup>('all');
  const [form, setForm] = useState<FormState>(EMPTY_FORM);
  const [testingId, setTestingId] = useState<number | null>(null);

  const catalogQuery = useQuery({
    queryKey: ['publishing-channels', 'catalog'],
    queryFn: async () => {
      const res = await api.get<{ data?: CatalogPlatform[] }>('/publishing-channels/catalog');
      return res.data?.data ?? [];
    },
    retry: false,
  });

  const catalog: CatalogPlatform[] =
    catalogQuery.data && catalogQuery.data.length > 0
      ? catalogQuery.data
      : DEFAULT_CATALOG.map((item) => ({
          ...item,
          connected: false,
          connected_count: 0,
          channels: [],
        }));

  const filteredCatalog = useMemo(() => {
    if (filterGroup === 'all') return catalog;
    return catalog.filter((item) => PLATFORM_GROUP[item.platform] === filterGroup);
  }, [catalog, filterGroup]);

  const connectedChannels = catalog.flatMap((p) => p.channels);

  const createMutation = useMutation({
    mutationFn: async (platform: PlatformKey) => {
      const credentials: Record<string, string> = {};
      const config: Record<string, string> = { default_status: form.default_status };

      if (platform === 'wordpress') {
        credentials.username = form.username.trim();
        credentials.app_password = form.app_password.trim();
      } else if (platform === 'wordpress_com') {
        credentials.site_identifier = form.site_url.trim();
        credentials.access_token = form.access_token.trim();
      } else if (platform === 'ghost') {
        credentials.admin_api_key = form.admin_api_key.trim();
      } else if (platform === 'webflow') {
        credentials.api_token = form.api_token.trim();
        config.collection_id = form.collection_id.trim();
      } else if (platform === 'webhook') {
        if (form.api_token.trim()) credentials.api_token = form.api_token.trim();
        if (form.webhook_secret.trim()) credentials.webhook_secret = form.webhook_secret.trim();
      } else if (platform === 'shopify') {
        credentials.shop_domain = form.site_url.trim();
        credentials.access_token = form.access_token.trim();
        config.blog_id = form.blog_id.trim();
      } else if (platform === 'haravan') {
        credentials.access_token = form.access_token.trim();
        config.blog_id = form.blog_id.trim();
      }

      const res = await api.post<{
        message?: string;
        test_result?: { success: boolean; message: string } | null;
      }>('/publishing-channels', {
        platform,
        name: form.name.trim() || `${platform.toUpperCase()} Channel`,
        site_url: form.site_url.trim() || null,
        credentials,
        config,
        test_on_save: true,
      });

      return res.data;
    },
    onSuccess: (data) => {
      queryClient.invalidateQueries({ queryKey: ['publishing-channels'] });
      if (data?.test_result && !data.test_result.success) {
        toast.warning(`Đã lưu kênh nhưng kiểm tra kết nối báo lỗi: ${data.test_result.message}`);
      } else {
        toast.success(data?.message || 'Đã kết nối kênh xuất bản thành công!');
      }
      setSelectedPlatform(null);
      setForm(EMPTY_FORM);
    },
    onError: (err: unknown) => {
      const msg =
        (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
        'Không thể lưu kênh xuất bản. Vui lòng kiểm tra thông tin kết nối.';
      toast.error(msg);
    },
  });

  const testMutation = useMutation({
    mutationFn: async (id: number) => {
      setTestingId(id);
      const res = await api.post<{ success: boolean; message: string }>(
        `/publishing-channels/${id}/test`
      );
      return res.data;
    },
    onSuccess: (data) => {
      queryClient.invalidateQueries({ queryKey: ['publishing-channels'] });
      if (data.success) {
        toast.success(data.message);
      } else {
        toast.error(data.message);
      }
    },
    onError: (err: unknown) => {
      const msg =
        (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
        'Kiểm tra kết nối thất bại.';
      toast.error(msg);
    },
    onSettled: () => setTestingId(null),
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => {
      await api.delete(`/publishing-channels/${id}`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['publishing-channels'] });
      toast.success('Đã ngắt kết nối kênh xuất bản.');
    },
    onError: () => toast.error('Không thể xóa kênh xuất bản.'),
  });

  const activePlatformMeta = catalog.find((c) => c.platform === selectedPlatform) ?? null;

  const openConnectModal = (platform: PlatformKey) => {
    const meta = catalog.find((c) => c.platform === platform);
    setForm({
      ...EMPTY_FORM,
      name: meta ? `${meta.name} chính` : '',
    });
    setSelectedPlatform(platform);
  };

  return (
    <div className="space-y-5">
      {/* Filter & Status Bar */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-[14px] border border-[#E8EDF3] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex flex-wrap items-center gap-1.5">
          {(
            [
              { key: 'all', label: `Tất cả (${catalog.length})` },
              { key: 'cms', label: 'CMS & Blog' },
              { key: 'commerce', label: 'Thương mại điện tử' },
              { key: 'webhook', label: 'Webhook API' },
            ] as const
          ).map((tab) => (
            <button
              key={tab.key}
              type="button"
              onClick={() => setFilterGroup(tab.key)}
              className={cn(
                'rounded-[9px] px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer',
                filterGroup === tab.key
                  ? 'bg-[#2583E9] text-white'
                  : 'bg-[#F8FAFC] text-[#667085] border border-[#E8EDF3] hover:border-[#2583E9]/40 hover:text-[#2583E9]'
              )}
            >
              {tab.label}
            </button>
          ))}
        </div>

        <div className="inline-flex items-center gap-2 text-xs font-semibold text-[#2583E9]">
          <Radio className="h-3.5 w-3.5 text-[#2583E9]" />
          <span>Đã kết nối: {connectedChannels.length} kênh</span>
        </div>
      </div>

      {/* Platform Cards */}
      <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        {filteredCatalog.map((item) => {
          const style = PLATFORM_STYLE[item.platform] ?? PLATFORM_STYLE.wordpress;
          const IconComp = style.icon;
          const isConnected = item.connected_count > 0;

          return (
            <div
              key={item.platform}
              className={cn(
                'group relative flex flex-col justify-between overflow-hidden rounded-[14px] border bg-white p-5 transition-all shadow-[0_1px_2px_rgba(16,24,40,0.03)]',
                isConnected
                  ? 'border-[#2583E9]/50'
                  : 'border-[#E8EDF3] hover:border-[#2583E9]/40'
              )}
            >
              <div>
                <div className="flex items-start justify-between gap-3">
                  <div className="flex items-center gap-3 min-w-0">
                    <div
                      className={cn(
                        'flex h-10 w-10 shrink-0 items-center justify-center rounded-[10px]',
                        style.bg,
                        style.color
                      )}
                    >
                      <IconComp className="h-5 w-5" />
                    </div>
                    <div className="min-w-0">
                      <h3 className="text-sm font-semibold text-[#172B4D] truncate">{item.name}</h3>
                      <span className="inline-block rounded-full bg-[#F8FAFC] border border-[#E8EDF3] px-2 py-0.5 text-[10px] font-medium text-[#667085] mt-0.5">
                        {item.category}
                      </span>
                    </div>
                  </div>

                  <span
                    className={cn(
                      'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-semibold shrink-0',
                      isConnected
                        ? 'bg-[#ECFDF5] text-[#16A36A]'
                        : 'bg-[#F8FAFC] text-[#667085] border border-[#E8EDF3]'
                    )}
                  >
                    {isConnected ? (
                      <>
                        <CheckCircle2 className="h-3 w-3 text-[#16A36A]" />
                        <span>{item.connected_count} kênh</span>
                      </>
                    ) : (
                      <span>Sẵn sàng</span>
                    )}
                  </span>
                </div>

                <p className="mt-3.5 text-xs leading-relaxed text-[#667085] min-h-[38px]">
                  {item.description}
                </p>
              </div>

              <div className="mt-4 pt-3.5 border-t border-[#E8EDF3] flex items-center justify-between gap-2">
                <button
                  type="button"
                  onClick={() => openConnectModal(item.platform)}
                  className={cn(
                    'inline-flex items-center gap-1.5 rounded-[9px] px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer',
                    isConnected
                      ? 'bg-[#EAF3FF] text-[#2583E9] hover:bg-[#2583E9] hover:text-white'
                      : 'bg-[#2583E9] text-white hover:bg-[#1474D4]'
                  )}
                >
                  <Plus className="h-3.5 w-3.5" />
                  <span>{isConnected ? 'Thêm kết nối' : 'Thiết lập kết nối'}</span>
                </button>
              </div>
            </div>
          );
        })}
      </div>

      {/* Connected Channels Table */}
      {connectedChannels.length > 0 && (
        <div className="rounded-[14px] border border-[#E8EDF3] bg-white overflow-hidden shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="px-5 py-3.5 border-b border-[#E8EDF3] bg-[#F8FAFC] flex items-center justify-between">
            <div>
              <h3 className="text-sm font-semibold text-[#172B4D]">
                Các kênh đã kết nối ({connectedChannels.length})
              </h3>
              <p className="text-xs text-[#667085]">
                Sẵn sàng xuất bản 1-click từ Kho nội dung và Trợ lý AI Aura.
              </p>
            </div>
          </div>

          <div className="divide-y divide-[#E8EDF3]">
            {connectedChannels.map((ch) => {
              const style = PLATFORM_STYLE[ch.platform] ?? PLATFORM_STYLE.wordpress;
              const IconComp = style.icon;
              return (
                <div
                  key={ch.id}
                  className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-3.5 hover:bg-[#F8FAFC] transition-colors"
                >
                  <div className="flex items-center gap-3 min-w-0">
                    <div
                      className={cn(
                        'flex h-8 w-8 shrink-0 items-center justify-center rounded-[9px]',
                        style.bg,
                        style.color
                      )}
                    >
                      <IconComp className="h-4 w-4" />
                    </div>
                    <div className="min-w-0">
                      <div className="flex items-center gap-2">
                        <p className="text-xs font-semibold text-[#172B4D] truncate">{ch.name}</p>
                        <span className="rounded-full bg-[#EAF3FF] px-2 py-0.5 text-[10px] font-semibold text-[#2583E9] uppercase">
                          {ch.platform}
                        </span>
                        {ch.connection_status === 'connected' ? (
                          <span className="text-[10px] font-semibold text-[#16A36A]">
                            ● Hoạt động
                          </span>
                        ) : ch.connection_status === 'error' ? (
                          <span className="text-[10px] font-semibold text-[#E35D5B] flex items-center gap-0.5">
                            <AlertCircle className="h-3 w-3" /> Lỗi kết nối
                          </span>
                        ) : (
                          <span className="text-[10px] font-medium text-[#98A2B3]">
                            ● Chưa kiểm tra
                          </span>
                        )}
                      </div>
                      <p className="text-[11px] text-[#667085] truncate mt-0.5">
                        {ch.site_url || 'Chưa đặt URL'}
                        {ch.last_error ? ` — ${ch.last_error}` : ''}
                      </p>
                    </div>
                  </div>

                  <div className="flex items-center gap-2 shrink-0">
                    <Button
                      variant="outline"
                      size="sm"
                      onClick={() => testMutation.mutate(ch.id)}
                      disabled={testingId === ch.id}
                      className="h-8 rounded-[9px] border-[#E8EDF3] text-xs text-[#2583E9] hover:bg-[#EAF3FF]"
                    >
                      {testingId === ch.id ? (
                        <Loader2 className="h-3.5 w-3.5 animate-spin mr-1" />
                      ) : (
                        <PlugZap className="h-3.5 w-3.5 mr-1 text-[#2583E9]" />
                      )}
                      Kiểm tra
                    </Button>
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => deleteMutation.mutate(ch.id)}
                      className="h-8 rounded-[9px] text-xs text-[#E35D5B] hover:text-[#E35D5B] hover:bg-[#FEF2F2]"
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {/* Connect Channel Dialog */}
      <Dialog
        open={selectedPlatform !== null}
        onOpenChange={(open) => {
          if (!open) setSelectedPlatform(null);
        }}
      >
        <DialogContent className="sm:max-w-lg rounded-[16px] border-[#E8EDF3] bg-white">
          <DialogHeader>
            <DialogTitle className="text-base font-semibold text-[#172B4D]">
              Kết nối {activePlatformMeta?.name}
            </DialogTitle>
            <DialogDescription className="text-xs text-[#667085]">
              {activePlatformMeta?.description} Mọi khóa API đều được mã hóa AES-256 an toàn.
            </DialogDescription>
          </DialogHeader>

          {selectedPlatform && (
            <form
              onSubmit={(e) => {
                e.preventDefault();
                createMutation.mutate(selectedPlatform);
              }}
              className="space-y-3.5 py-2"
            >
              <div>
                <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                  Tên gợi nhớ kênh *
                </label>
                <Input
                  required
                  value={form.name}
                  onChange={(e) => setForm({ ...form, name: e.target.value })}
                  placeholder="VD: Blog chính công ty"
                  className="rounded-[9px]"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                  {selectedPlatform === 'webhook'
                    ? 'Webhook Endpoint URL *'
                    : selectedPlatform === 'shopify'
                      ? 'Shopify Domain (*.myshopify.com) *'
                      : selectedPlatform === 'wordpress_com'
                        ? 'Tên miền hoặc Site ID WordPress.com *'
                        : 'Website URL *'}
                </label>
                <Input
                  required={selectedPlatform !== 'haravan'}
                  value={form.site_url}
                  onChange={(e) => setForm({ ...form, site_url: e.target.value })}
                  placeholder={
                    selectedPlatform === 'webhook'
                      ? 'https://api.yoursite.com/webhooks/auraseo'
                      : selectedPlatform === 'shopify'
                        ? 'my-store.myshopify.com'
                        : 'https://yourwebsite.com'
                  }
                  className="rounded-[9px]"
                />
              </div>

              {selectedPlatform === 'wordpress' && (
                <>
                  <div>
                    <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                      Username WordPress *
                    </label>
                    <Input
                      required
                      autoComplete="off"
                      value={form.username}
                      onChange={(e) => setForm({ ...form, username: e.target.value })}
                      placeholder="admin"
                      className="rounded-[9px]"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                      Application Password *
                    </label>
                    <Input
                      required
                      type="password"
                      autoComplete="new-password"
                      value={form.app_password}
                      onChange={(e) => setForm({ ...form, app_password: e.target.value })}
                      placeholder="xxxx xxxx xxxx xxxx"
                      className="rounded-[9px]"
                    />
                  </div>
                </>
              )}

              {(selectedPlatform === 'wordpress_com' ||
                selectedPlatform === 'shopify' ||
                selectedPlatform === 'haravan') && (
                <div>
                  <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                    {selectedPlatform === 'wordpress_com'
                      ? 'OAuth2 Access Token *'
                      : selectedPlatform === 'shopify'
                        ? 'Shopify Admin Access Token *'
                        : 'Haravan Omni Access Token *'}
                  </label>
                  <Input
                    required
                    type="password"
                    value={form.access_token}
                    onChange={(e) => setForm({ ...form, access_token: e.target.value })}
                    placeholder="shpat_... / Bearer token"
                    className="rounded-[9px]"
                  />
                </div>
              )}

              {(selectedPlatform === 'shopify' || selectedPlatform === 'haravan') && (
                <div>
                  <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                    Blog ID *
                  </label>
                  <Input
                    required
                    value={form.blog_id}
                    onChange={(e) => setForm({ ...form, blog_id: e.target.value })}
                    placeholder={
                      selectedPlatform === 'shopify'
                        ? 'gid://shopify/Blog/123456 hoặc 123456'
                        : 'VD: 1000123456'
                    }
                    className="rounded-[9px]"
                  />
                </div>
              )}

              {selectedPlatform === 'ghost' && (
                <div>
                  <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                    Ghost Admin API Key (định dạng id:secret) *
                  </label>
                  <Input
                    required
                    type="password"
                    value={form.admin_api_key}
                    onChange={(e) => setForm({ ...form, admin_api_key: e.target.value })}
                    placeholder="64f1a...:9a8b7c6d..."
                    className="rounded-[9px]"
                  />
                </div>
              )}

              {selectedPlatform === 'webflow' && (
                <>
                  <div>
                    <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                      Webflow API Token *
                    </label>
                    <Input
                      required
                      type="password"
                      value={form.api_token}
                      onChange={(e) => setForm({ ...form, api_token: e.target.value })}
                      placeholder="Webflow Data API v2 token"
                      className="rounded-[9px]"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                      CMS Collection ID *
                    </label>
                    <Input
                      required
                      value={form.collection_id}
                      onChange={(e) => setForm({ ...form, collection_id: e.target.value })}
                      placeholder="VD: 65a1b2c3d4e5f6..."
                      className="rounded-[9px]"
                    />
                  </div>
                </>
              )}

              {selectedPlatform === 'webhook' && (
                <>
                  <div>
                    <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                      Bearer API Token (tùy chọn)
                    </label>
                    <Input
                      type="password"
                      value={form.api_token}
                      onChange={(e) => setForm({ ...form, api_token: e.target.value })}
                      placeholder="Gửi kèm header Authorization: Bearer ..."
                      className="rounded-[9px]"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                      Webhook Signing Secret (tùy chọn)
                    </label>
                    <Input
                      type="password"
                      value={form.webhook_secret}
                      onChange={(e) => setForm({ ...form, webhook_secret: e.target.value })}
                      placeholder="Ký HMAC-SHA256 trong header X-AuraSEO-Signature"
                      className="rounded-[9px]"
                    />
                  </div>
                </>
              )}

              <div>
                <label className="block text-xs font-semibold text-[#172B4D] mb-1">
                  Trạng thái mặc định khi xuất bản
                </label>
                <div className="flex items-center gap-2">
                  {(['draft', 'publish'] as const).map((st) => (
                    <button
                      key={st}
                      type="button"
                      onClick={() => setForm({ ...form, default_status: st })}
                      className={cn(
                        'rounded-[9px] border px-3 py-1.5 text-xs font-semibold cursor-pointer transition-colors',
                        form.default_status === st
                          ? 'border-[#2583E9] bg-[#2583E9] text-white'
                          : 'border-[#E8EDF3] bg-white text-[#667085] hover:bg-[#EAF3FF] hover:text-[#2583E9]'
                      )}
                    >
                      {st === 'draft' ? 'Lưu bản nháp (Draft)' : 'Xuất bản ngay (Publish)'}
                    </button>
                  ))}
                </div>
              </div>

              <DialogFooter className="pt-2">
                <Button
                  type="button"
                  variant="outline"
                  onClick={() => setSelectedPlatform(null)}
                  className="rounded-[9px] border-[#E8EDF3] text-xs text-[#667085]"
                >
                  Hủy
                </Button>
                <Button
                  type="submit"
                  disabled={createMutation.isPending}
                  className="rounded-[9px] bg-[#2583E9] hover:bg-[#1474D4] text-xs font-semibold text-white"
                >
                  {createMutation.isPending && (
                    <Loader2 className="h-3.5 w-3.5 animate-spin mr-1.5" />
                  )}
                  Lưu &amp; Kiểm tra kết nối
                </Button>
              </DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
