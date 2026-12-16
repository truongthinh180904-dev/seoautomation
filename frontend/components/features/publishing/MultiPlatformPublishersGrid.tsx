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
  wordpress: { icon: Globe, bg: 'bg-[#CFEBFC]', color: 'text-[#0b5fa5]' },
  wordpress_com: { icon: Globe, bg: 'bg-[#27A4F2]', color: 'text-white' },
  ghost: { icon: Ghost, bg: 'bg-[#0f2537]', color: 'text-white' },
  webflow: { icon: Layers, bg: 'bg-[#3EAEF4]', color: 'text-white' },
  webhook: { icon: Webhook, bg: 'bg-[#CFEBFC]', color: 'text-[#0b5fa5]' },
  shopify: { icon: ShoppingBag, bg: 'bg-emerald-600', color: 'text-white' },
  haravan: { icon: Store, bg: 'bg-[#0b5fa5]', color: 'text-white' },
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
      {/* AuraSEO Azure Filter & Status Bar (5px radius, #0060AF deep accent) */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-[5px] border border-[#CFEBFC] bg-gradient-to-r from-[#CFEBFC]/40 via-[#f5faff] to-white px-4 py-3">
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
                'rounded-[5px] px-3 py-1 text-xs font-semibold transition-all cursor-pointer',
                filterGroup === tab.key
                  ? 'bg-[#0060AF] text-white shadow-2xs'
                  : 'bg-white text-[#52718a] border border-[#d9ecfa] hover:border-[#6EC2F7] hover:text-[#0060AF]'
              )}
            >
              {tab.label}
            </button>
          ))}
        </div>

        <div className="inline-flex items-center gap-2 text-xs font-bold text-[#0060AF]">
          <Radio className="h-3.5 w-3.5 text-[#0060AF]" />
          <span>Đã kết nối: {connectedChannels.length} kênh</span>
        </div>
      </div>

      {/* AuraSEO Distinctive Platform Cards (5px radius) */}
      <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        {filteredCatalog.map((item) => {
          const style = PLATFORM_STYLE[item.platform] ?? PLATFORM_STYLE.wordpress;
          const IconComp = style.icon;
          const isConnected = item.connected_count > 0;

          return (
            <div
              key={item.platform}
              className={cn(
                'group relative flex flex-col justify-between overflow-hidden rounded-[5px] border bg-white p-5 transition-all hover:-translate-y-0.5 hover:shadow-md hover:shadow-[#0060AF]/10',
                isConnected ? 'border-[#0060AF]' : 'border-[#d9ecfa] hover:border-[#6EC2F7]'
              )}
            >
              {/* Top Signature Accent Bar */}
              <div
                className={cn(
                  'absolute inset-x-0 top-0 h-1',
                  isConnected
                    ? 'bg-gradient-to-r from-[#0060AF] via-[#27A4F2] to-[#6EC2F7]'
                    : 'bg-[#CFEBFC]'
                )}
              />

              <div className="pt-1">
                <div className="flex items-start justify-between gap-3">
                  <div className="flex items-center gap-3 min-w-0">
                    <div
                      className={cn(
                        'flex h-11 w-11 shrink-0 items-center justify-center rounded-[5px] shadow-2xs',
                        style.bg,
                        style.color
                      )}
                    >
                      <IconComp className="h-5 w-5" />
                    </div>
                    <div className="min-w-0">
                      <h3 className="text-sm font-bold text-[#0060AF] truncate">{item.name}</h3>
                      <span className="inline-block rounded-[5px] bg-[#eef7fe] px-1.5 py-0.5 text-[10px] font-semibold text-[#0060AF] mt-0.5">
                        {item.category}
                      </span>
                    </div>
                  </div>

                  <span
                    className={cn(
                      'inline-flex items-center gap-1 rounded-[5px] px-2.5 py-1 text-[11px] font-semibold shrink-0',
                      isConnected
                        ? 'bg-[#CFEBFC] text-[#0060AF]'
                        : 'bg-[#f5faff] text-[#627d98] border border-[#d9ecfa]'
                    )}
                  >
                    {isConnected ? (
                      <>
                        <CheckCircle2 className="h-3 w-3 text-[#0060AF]" />
                        <span>{item.connected_count} kênh</span>
                      </>
                    ) : (
                      <span>Sẵn sàng</span>
                    )}
                  </span>
                </div>

                <p className="mt-3.5 text-xs leading-relaxed text-[#52718a] min-h-[38px]">
                  {item.description}
                </p>
              </div>

              <div className="mt-4 pt-3 border-t border-[#eef7fe] flex items-center justify-between gap-2">
                <button
                  type="button"
                  onClick={() => openConnectModal(item.platform)}
                  className={cn(
                    'inline-flex items-center gap-1.5 rounded-[5px] px-3.5 py-2 text-xs font-semibold transition-all cursor-pointer',
                    isConnected
                      ? 'bg-[#CFEBFC]/65 text-[#0060AF] hover:bg-[#CFEBFC]'
                      : 'bg-[#0060AF] text-white hover:bg-[#005299] shadow-xs'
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
        <div className="rounded-2xl border border-[#9FD7F9] bg-white overflow-hidden shadow-2xs">
          <div className="px-5 py-3.5 border-b border-[#CFEBFC] bg-[#f8fcff] flex items-center justify-between">
            <div>
              <h3 className="text-sm font-bold text-[#0f2537]">
                Các kênh đã kết nối ({connectedChannels.length})
              </h3>
              <p className="text-xs text-[#52718a]">
                Sẵn sàng xuất bản 1-click từ Kho nội dung và Trợ lý AI Aura.
              </p>
            </div>
          </div>

          <div className="divide-y divide-[#eef7fe]">
            {connectedChannels.map((ch) => {
              const style = PLATFORM_STYLE[ch.platform] ?? PLATFORM_STYLE.wordpress;
              const IconComp = style.icon;
              return (
                <div
                  key={ch.id}
                  className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-3.5 hover:bg-[#f8fcff] transition-colors"
                >
                  <div className="flex items-center gap-3 min-w-0">
                    <div
                      className={cn(
                        'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg',
                        style.bg,
                        style.color
                      )}
                    >
                      <IconComp className="h-4 w-4" />
                    </div>
                    <div className="min-w-0">
                      <div className="flex items-center gap-2">
                        <p className="text-xs font-bold text-[#0f2537] truncate">{ch.name}</p>
                        <span className="rounded-full bg-[#CFEBFC]/70 px-2 py-0.5 text-[10px] font-semibold text-[#0b5fa5] uppercase">
                          {ch.platform}
                        </span>
                        {ch.connection_status === 'connected' ? (
                          <span className="text-[10px] font-semibold text-emerald-600">
                            ● Hoạt động
                          </span>
                        ) : ch.connection_status === 'error' ? (
                          <span className="text-[10px] font-semibold text-rose-600 flex items-center gap-0.5">
                            <AlertCircle className="h-3 w-3" /> Lỗi kết nối
                          </span>
                        ) : (
                          <span className="text-[10px] font-medium text-[#627d98]">
                            ● Chưa kiểm tra
                          </span>
                        )}
                      </div>
                      <p className="text-[11px] text-[#52718a] truncate mt-0.5">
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
                      className="h-8 rounded-lg border-[#9FD7F9] text-xs text-[#0b5fa5] hover:bg-[#CFEBFC]/40"
                    >
                      {testingId === ch.id ? (
                        <Loader2 className="h-3.5 w-3.5 animate-spin mr-1" />
                      ) : (
                        <PlugZap className="h-3.5 w-3.5 mr-1 text-[#27A4F2]" />
                      )}
                      Kiểm tra
                    </Button>
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => deleteMutation.mutate(ch.id)}
                      className="h-8 rounded-lg text-xs text-rose-600 hover:text-rose-700 hover:bg-rose-50"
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
        <DialogContent className="sm:max-w-lg rounded-2xl border-[#9FD7F9]">
          <DialogHeader>
            <DialogTitle className="text-base font-bold text-[#0f2537]">
              Kết nối {activePlatformMeta?.name}
            </DialogTitle>
            <DialogDescription className="text-xs text-[#52718a]">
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
                <label className="block text-xs font-semibold text-[#0f2537] mb-1">
                  Tên gợi nhớ kênh *
                </label>
                <Input
                  required
                  value={form.name}
                  onChange={(e) => setForm({ ...form, name: e.target.value })}
                  placeholder="VD: Blog chính công ty"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-[#0f2537] mb-1">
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
                />
              </div>

              {selectedPlatform === 'wordpress' && (
                <>
                  <div>
                    <label className="block text-xs font-semibold text-[#0f2537] mb-1">
                      Username WordPress *
                    </label>
                    <Input
                      required
                      value={form.username}
                      onChange={(e) => setForm({ ...form, username: e.target.value })}
                      placeholder="admin"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-[#0f2537] mb-1">
                      Application Password *
                    </label>
                    <Input
                      required
                      type="password"
                      value={form.app_password}
                      onChange={(e) => setForm({ ...form, app_password: e.target.value })}
                      placeholder="xxxx xxxx xxxx xxxx"
                    />
                  </div>
                </>
              )}

              {(selectedPlatform === 'wordpress_com' ||
                selectedPlatform === 'shopify' ||
                selectedPlatform === 'haravan') && (
                <div>
                  <label className="block text-xs font-semibold text-[#0f2537] mb-1">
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
                  />
                </div>
              )}

              {(selectedPlatform === 'shopify' || selectedPlatform === 'haravan') && (
                <div>
                  <label className="block text-xs font-semibold text-[#0f2537] mb-1">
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
                  />
                </div>
              )}

              {selectedPlatform === 'ghost' && (
                <div>
                  <label className="block text-xs font-semibold text-[#0f2537] mb-1">
                    Ghost Admin API Key (định dạng id:secret) *
                  </label>
                  <Input
                    required
                    type="password"
                    value={form.admin_api_key}
                    onChange={(e) => setForm({ ...form, admin_api_key: e.target.value })}
                    placeholder="64f1a...:9a8b7c6d..."
                  />
                </div>
              )}

              {selectedPlatform === 'webflow' && (
                <>
                  <div>
                    <label className="block text-xs font-semibold text-[#0f2537] mb-1">
                      Webflow API Token *
                    </label>
                    <Input
                      required
                      type="password"
                      value={form.api_token}
                      onChange={(e) => setForm({ ...form, api_token: e.target.value })}
                      placeholder="Webflow Data API v2 token"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-[#0f2537] mb-1">
                      CMS Collection ID *
                    </label>
                    <Input
                      required
                      value={form.collection_id}
                      onChange={(e) => setForm({ ...form, collection_id: e.target.value })}
                      placeholder="VD: 65a1b2c3d4e5f6..."
                    />
                  </div>
                </>
              )}

              {selectedPlatform === 'webhook' && (
                <>
                  <div>
                    <label className="block text-xs font-semibold text-[#0f2537] mb-1">
                      Bearer API Token (tùy chọn)
                    </label>
                    <Input
                      type="password"
                      value={form.api_token}
                      onChange={(e) => setForm({ ...form, api_token: e.target.value })}
                      placeholder="Gửi kèm header Authorization: Bearer ..."
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-[#0f2537] mb-1">
                      Webhook Signing Secret (tùy chọn)
                    </label>
                    <Input
                      type="password"
                      value={form.webhook_secret}
                      onChange={(e) => setForm({ ...form, webhook_secret: e.target.value })}
                      placeholder="Ký HMAC-SHA256 trong header X-AuraSEO-Signature"
                    />
                  </div>
                </>
              )}

              <div>
                <label className="block text-xs font-semibold text-[#0f2537] mb-1">
                  Trạng thái mặc định khi xuất bản
                </label>
                <div className="flex items-center gap-2">
                  {(['draft', 'publish'] as const).map((st) => (
                    <button
                      key={st}
                      type="button"
                      onClick={() => setForm({ ...form, default_status: st })}
                      className={cn(
                        'rounded-xl border px-3 py-1.5 text-xs font-semibold cursor-pointer transition-colors',
                        form.default_status === st
                          ? 'border-[#27A4F2] bg-[#27A4F2] text-white'
                          : 'border-[#d9ecfa] bg-white text-[#52718a] hover:bg-[#CFEBFC]/35'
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
                  className="rounded-xl border-[#d9ecfa] text-xs"
                >
                  Hủy
                </Button>
                <Button
                  type="submit"
                  disabled={createMutation.isPending}
                  className="rounded-xl bg-[#27A4F2] hover:bg-[#3EAEF4] text-xs font-semibold text-white"
                >
                  {createMutation.isPending && (
                    <Loader2 className="h-3.5 w-3.5 animate-spin mr-1.5" />
                  )}
                  Lưu & Kiểm tra kết nối
                </Button>
              </DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
