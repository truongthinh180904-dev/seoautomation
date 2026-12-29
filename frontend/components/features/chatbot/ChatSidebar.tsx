'use client';

import React, { useState, useMemo } from 'react';
import {
  Plus,
  Search,
  MessageSquare,
  Pin,
  Trash2,
  Globe,
  Building2,
  ChevronDown,
  Sparkles,
  Check,
  X,
  Layers,
  PenTool,
  CheckCircle2,
  SearchCode,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAuthStore } from '@/stores/authStore';
import { useWordPressSites } from '@/hooks/useWordPressSites';
import { cn } from '@/lib/utils';

export interface ConversationItem {
  id: string;
  uuid: string;
  title: string;
  workspaceId: number;
  websiteId?: number;
  websiteName?: string;
  websiteUrl?: string;
  mode: 'general' | 'research' | 'writing' | 'audit' | 'bulk';
  pinned: boolean;
  lastMessageAt: string;
  messageCount: number;
}

interface ChatSidebarProps {
  conversations: ConversationItem[];
  activeConversationId: string | null;
  onSelectConversation: (id: string) => void;
  onNewConversation: () => void;
  onTogglePin: (id: string) => void;
  onDeleteConversation: (id: string) => void;
  selectedWebsiteId?: number;
  onSelectWebsite?: (websiteId: number) => void;
  className?: string;
  onCloseMobile?: () => void;
}

export function ChatSidebar({
  conversations,
  activeConversationId,
  onSelectConversation,
  onNewConversation,
  onTogglePin,
  onDeleteConversation,
  selectedWebsiteId,
  onSelectWebsite,
  className,
  onCloseMobile,
}: ChatSidebarProps) {
  const [searchQuery, setSearchQuery] = useState('');

  // Tenancy Store
  const user = useAuthStore((state) => state.user);
  const activeWorkspaceId = useAuthStore((state) => state.activeWorkspaceId);
  const setActiveWorkspaceId = useAuthStore(
    (state) => state.setActiveWorkspaceId
  );

  // WordPress Sites Hook
  const { data: sitesData, isLoading: isLoadingSites } = useWordPressSites();
  const sites = sitesData?.data || [];

  const activeWorkspace = user?.workspaces?.find(
    (ws) => ws.id === activeWorkspaceId
  ) || {
    id: activeWorkspaceId || 1,
    name: 'Workspace mặc định',
    slug: 'default',
    status: 'active',
  };

  const activeWebsite = sites.find((s) => s.id === selectedWebsiteId) || sites[0];

  // Filter conversations
  const filteredConversations = useMemo(() => {
    return conversations.filter((c) =>
      c.title.toLowerCase().includes(searchQuery.toLowerCase())
    );
  }, [conversations, searchQuery]);

  const pinnedConversations = useMemo(
    () => filteredConversations.filter((c) => c.pinned),
    [filteredConversations]
  );

  const unpinnedConversations = useMemo(
    () => filteredConversations.filter((c) => !c.pinned),
    [filteredConversations]
  );

  const getModeBadge = (mode: ConversationItem['mode']) => {
    switch (mode) {
      case 'research':
        return <Badge variant="secondary" className="text-[10px] h-4 py-0">Nghiên cứu</Badge>;
      case 'writing':
        return <Badge variant="secondary" className="text-[10px] h-4 py-0">Viết bài</Badge>;
      case 'audit':
        return <Badge variant="secondary" className="text-[10px] h-4 py-0">SEO Audit</Badge>;
      case 'bulk':
        return <Badge variant="secondary" className="text-[10px] h-4 py-0">Bulk</Badge>;
      default:
        return null;
    }
  };

  return (
    <aside
      className={cn(
        'flex h-full w-full flex-col border-r border-[#E8EDF3] bg-white select-none',
        className
      )}
    >
      {/* Top Header: Tenancy Selectors */}
      <div className="flex flex-col gap-2 border-b border-[#E8EDF3] p-3">
        {/* Mobile close button */}
        {onCloseMobile && (
          <div className="flex items-center justify-between md:hidden pb-1">
            <span className="text-xs font-semibold text-[#667085] uppercase">
              Menu Hội Thoại
            </span>
            <Button
              type="button"
              variant="ghost"
              size="icon-xs"
              onClick={onCloseMobile}
            >
              <X className="h-4 w-4" />
            </Button>
          </div>
        )}

        {/* Workspace Selector */}
        <div className="flex items-center justify-between">
          <DropdownMenu>
            <DropdownMenuTrigger className="flex items-center gap-2 rounded-[9px] border border-[#E8EDF3] bg-[#F8FAFC] px-2.5 py-1.5 text-xs font-medium text-[#172B4D] hover:bg-[#F1F5F9] transition-colors w-full justify-between cursor-pointer">
              <div className="flex items-center gap-2 truncate">
                <Building2 className="h-3.5 w-3.5 text-[#2583E9] shrink-0" />
                <span className="truncate" suppressHydrationWarning>{activeWorkspace.name}</span>
              </div>
              <ChevronDown className="h-3 w-3 text-[#98A2B3] shrink-0" />
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-56" align="start">
              <DropdownMenuLabel className="text-xs">Chuyển Workspace</DropdownMenuLabel>
              <DropdownMenuSeparator />
              {user?.workspaces && user.workspaces.length > 0 ? (
                user.workspaces.map((ws) => (
                  <DropdownMenuItem
                    key={ws.id}
                    onClick={() => setActiveWorkspaceId(ws.id)}
                    className="text-xs flex items-center justify-between cursor-pointer"
                  >
                    <span>{ws.name}</span>
                    {ws.id === activeWorkspaceId && (
                      <Check className="h-3.5 w-3.5 text-[#2583E9]" />
                    )}
                  </DropdownMenuItem>
                ))
              ) : (
                <DropdownMenuItem disabled className="text-xs">
                  {activeWorkspace.name} (Hiện tại)
                </DropdownMenuItem>
              )}
            </DropdownMenuContent>
          </DropdownMenu>
        </div>

        {/* Website Selector */}
        <div className="flex items-center justify-between">
          <DropdownMenu>
            <DropdownMenuTrigger className="flex items-center gap-2 rounded-[9px] border border-[#E8EDF3] bg-[#F8FAFC] px-2.5 py-1.5 text-xs font-medium text-[#172B4D] hover:bg-[#F1F5F9] transition-colors w-full justify-between cursor-pointer">
              <div className="flex items-center gap-2 truncate">
                <Globe className="h-3.5 w-3.5 text-[#3895E8] shrink-0" />
                <span className="truncate">
                  {activeWebsite ? activeWebsite.name : 'Chưa kết nối Website'}
                </span>
              </div>
              <ChevronDown className="h-3 w-3 text-[#98A2B3] shrink-0" />
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-64" align="start">
              <DropdownMenuLabel className="text-xs">
                Website WordPress Đích
              </DropdownMenuLabel>
              <DropdownMenuSeparator />
              {isLoadingSites ? (
                <div className="p-2 text-xs text-[#667085] text-center">
                  Đang tải danh sách site...
                </div>
              ) : sites.length > 0 ? (
                sites.map((site) => (
                  <DropdownMenuItem
                    key={site.id}
                    onClick={() => onSelectWebsite?.(site.id)}
                    className="text-xs flex items-center justify-between cursor-pointer"
                  >
                    <div className="flex flex-col truncate pr-2">
                      <span className="font-medium truncate">{site.name}</span>
                      <span className="text-[10px] text-[#98A2B3] truncate">
                        {site.url}
                      </span>
                    </div>
                    {site.id === (selectedWebsiteId || sites[0]?.id) && (
                      <Check className="h-3.5 w-3.5 text-[#2583E9] shrink-0" />
                    )}
                  </DropdownMenuItem>
                ))
              ) : (
                <DropdownMenuItem disabled className="text-xs">
                  Chưa có website WordPress nào
                </DropdownMenuItem>
              )}
            </DropdownMenuContent>
          </DropdownMenu>
        </div>

        {/* New Chat Button */}
        <Button
          type="button"
          onClick={onNewConversation}
          className="w-full gap-2 text-xs font-semibold h-8.5 mt-1"
        >
          <Plus className="h-4 w-4" />
          Tạo Cuộc Trò Chuyện Mới
        </Button>
      </div>

      {/* Search Input */}
      <div className="p-3 pb-2">
        <div className="relative">
          <Search className="absolute left-2.5 top-2.5 h-3.5 w-3.5 text-[#98A2B3]" />
          <Input
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            placeholder="Tìm kiếm hội thoại..."
            className="h-8 pl-8 text-xs rounded-[9px] border-[#E8EDF3] bg-[#F8FAFC]"
          />
          {searchQuery && (
            <button
              type="button"
              onClick={() => setSearchQuery('')}
              className="absolute right-2.5 top-2.5 text-[#98A2B3] hover:text-[#172B4D]"
            >
              <X className="h-3 w-3" />
            </button>
          )}
        </div>
      </div>

      {/* Conversation List Scroll Area */}
      <div className="flex-1 overflow-y-auto px-2 py-1 space-y-4">
        {/* Pinned Section */}
        {pinnedConversations.length > 0 && (
          <div className="space-y-1">
            <div className="flex items-center gap-1 px-2 text-[11px] font-semibold text-[#98A2B3] uppercase tracking-wider">
              <Pin className="h-3 w-3 text-[#E9A23B] rotate-45" />
              <span>Đã Ghim ({pinnedConversations.length})</span>
            </div>
            {pinnedConversations.map((conv) => {
              const isActive =
                conv.id === activeConversationId || conv.uuid === activeConversationId;
              return (
                <div
                  key={conv.uuid || conv.id}
                  onClick={() => onSelectConversation(conv.uuid || conv.id)}
                  className={cn(
                    'group relative flex cursor-pointer items-center justify-between rounded-[9px] px-2.5 py-2 text-xs transition-colors',
                    isActive
                      ? 'bg-[#EAF3FF] text-[#2583E9] font-semibold'
                      : 'text-[#172B4D] hover:bg-[#F8FAFC]'
                  )}
                >
                  <div className="flex items-center gap-2 truncate pr-2">
                    <MessageSquare
                      className={cn(
                        'h-3.5 w-3.5 shrink-0',
                        isActive ? 'text-[#2583E9]' : 'text-[#98A2B3]'
                      )}
                    />
                    <div className="truncate">
                      <p className="truncate leading-snug">{conv.title}</p>
                      <span
                        className={cn(
                          'text-[10px]',
                          isActive ? 'text-[#2583E9]/80' : 'text-[#98A2B3]'
                        )}
                      >
                        {conv.lastMessageAt}
                      </span>
                    </div>
                  </div>

                  {/* Actions */}
                  <div className="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                    <button
                      type="button"
                      onClick={(e) => {
                        e.stopPropagation();
                        onTogglePin(conv.id);
                      }}
                      className="p-1 rounded-md hover:bg-white text-[#667085]"
                      title="Bỏ ghim"
                    >
                      <Pin className="h-3 w-3 text-[#E9A23B] fill-[#E9A23B]" />
                    </button>
                    <button
                      type="button"
                      onClick={(e) => {
                        e.stopPropagation();
                        onDeleteConversation(conv.id);
                      }}
                      className="p-1 rounded-md hover:bg-[#FEF2F2] hover:text-[#E35D5B] text-[#667085]"
                      title="Xóa hội thoại"
                    >
                      <Trash2 className="h-3 w-3" />
                    </button>
                  </div>
                </div>
              );
            })}
          </div>
        )}

        {/* Recent Conversations */}
        <div className="space-y-1">
          <div className="flex items-center gap-1 px-2 text-[11px] font-semibold text-[#98A2B3] uppercase tracking-wider">
            <span>Hội Thoại Gần Đây ({unpinnedConversations.length})</span>
          </div>

          {unpinnedConversations.length === 0 && pinnedConversations.length === 0 ? (
            <div className="py-6 text-center text-xs text-[#98A2B3]">
              {searchQuery ? 'Không tìm thấy cuộc trò chuyện phù hợp.' : 'Chưa có cuộc trò chuyện nào.'}
            </div>
          ) : (
            unpinnedConversations.map((conv) => {
              const isActive =
                conv.id === activeConversationId || conv.uuid === activeConversationId;
              return (
                <div
                  key={conv.uuid || conv.id}
                  onClick={() => onSelectConversation(conv.uuid || conv.id)}
                  className={cn(
                    'group relative flex cursor-pointer items-center justify-between rounded-[9px] px-2.5 py-2 text-xs transition-colors',
                    isActive
                      ? 'bg-[#EAF3FF] text-[#2583E9] font-semibold'
                      : 'text-[#172B4D] hover:bg-[#F8FAFC]'
                  )}
                >
                  <div className="flex items-center gap-2 truncate pr-2">
                    <MessageSquare
                      className={cn(
                        'h-3.5 w-3.5 shrink-0',
                        isActive ? 'text-[#2583E9]' : 'text-[#98A2B3]'
                      )}
                    />
                    <div className="truncate">
                      <p className="truncate leading-snug">{conv.title}</p>
                      <div className="flex items-center gap-1.5">
                        <span
                          className={cn(
                            'text-[10px]',
                            isActive ? 'text-[#2583E9]/80' : 'text-[#98A2B3]'
                          )}
                        >
                          {conv.lastMessageAt}
                        </span>
                        {!isActive && getModeBadge(conv.mode)}
                      </div>
                    </div>
                  </div>

                  {/* Actions */}
                  <div className="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                    <button
                      type="button"
                      onClick={(e) => {
                        e.stopPropagation();
                        onTogglePin(conv.uuid || conv.id);
                      }}
                      className="p-1 rounded-md hover:bg-white text-[#667085]"
                      title="Ghim hội thoại"
                    >
                      <Pin className="h-3 w-3" />
                    </button>
                    <button
                      type="button"
                      onClick={(e) => {
                        e.stopPropagation();
                        onDeleteConversation(conv.uuid || conv.id);
                      }}
                      className="p-1 rounded-md hover:bg-[#FEF2F2] hover:text-[#E35D5B] text-[#667085]"
                      title="Xóa hội thoại"
                    >
                      <Trash2 className="h-3 w-3" />
                    </button>
                  </div>
                </div>
              );
            })
          )}
        </div>
      </div>

      {/* Footer Model info */}
      <div className="border-t border-[#E8EDF3] p-3 text-[11px] text-[#667085] bg-[#F8FAFC] flex items-center justify-between">
        <div className="flex items-center gap-1.5">
          <Sparkles className="h-3.5 w-3.5 text-[#2583E9]" />
          <span className="font-semibold text-[#172B4D]">Aura Assistant v3.1</span>
        </div>
        <Badge variant="secondary" className="text-[10px] py-0 px-2 h-4.5">
          Gemini 3.1 Pro
        </Badge>
      </div>
    </aside>
  );
}
