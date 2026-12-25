"use client";

import React from 'react';
import { Trash2, Target, Network, CalendarClock, Layers, X } from 'lucide-react';
import { Button } from '@/components/ui/button';

interface KeywordBulkActionsProps {
  selectedIds: number[];
  onClearSelection: () => void;
  onBulkDelete: () => void;
  onAssignCampaign: () => void;
  onAssignCluster: () => void;
  onSchedule: () => void;
  onBulkGenerate: () => void;
  isDeleting: boolean;
}

export default function KeywordBulkActions({
  selectedIds,
  onClearSelection,
  onBulkDelete,
  onAssignCampaign,
  onAssignCluster,
  onSchedule,
  onBulkGenerate,
  isDeleting,
}: KeywordBulkActionsProps) {
  if (selectedIds.length === 0) return null;

  return (
    <div className="fixed bottom-6 left-1/2 -translate-x-1/2 bg-[#172B4D] text-white px-5 py-3 rounded-[14px] shadow-[0_8px_24px_rgba(23,43,77,0.18)] flex flex-wrap items-center gap-3 border border-[#243B61] z-50 animate-in slide-in-from-bottom-6 duration-300">
      <div className="flex items-center gap-2.5 pr-2">
        <span className="flex items-center justify-center bg-[#2583E9] text-white font-semibold px-2.5 py-0.5 rounded-full text-xs min-w-[24px]">
          {selectedIds.length}
        </span>
        <span className="text-xs font-medium text-white/90">từ khóa đã chọn</span>
        <button
          onClick={onClearSelection}
          className="text-white/60 hover:text-white transition-colors p-1 rounded-[8px] hover:bg-white/10"
          title="Bỏ chọn"
        >
          <X className="w-3.5 h-3.5" />
        </button>
      </div>

      <div className="hidden sm:block w-px h-5 bg-white/15" />

      <div className="flex flex-wrap items-center gap-1.5">
        <Button
          size="sm"
          variant="ghost"
          onClick={onAssignCampaign}
          className="h-8 text-xs font-medium text-white/90 hover:text-white hover:bg-white/10 rounded-[9px]"
        >
          <Target className="w-3.5 h-3.5 mr-1.5 text-[#3895E8]" />
          Gán Chiến dịch
        </Button>

        <Button
          size="sm"
          variant="ghost"
          onClick={onAssignCluster}
          className="h-8 text-xs font-medium text-white/90 hover:text-white hover:bg-white/10 rounded-[9px]"
        >
          <Network className="w-3.5 h-3.5 mr-1.5 text-[#3895E8]" />
          Gán Cụm chủ đề
        </Button>

        <Button
          size="sm"
          variant="ghost"
          onClick={onSchedule}
          className="h-8 text-xs font-medium text-white/90 hover:text-white hover:bg-white/10 rounded-[9px]"
        >
          <CalendarClock className="w-3.5 h-3.5 mr-1.5 text-[#16A36A]" />
          Lập lịch đăng
        </Button>

        <Button
          size="sm"
          onClick={onBulkGenerate}
          className="h-8 text-xs font-medium bg-[#2583E9] hover:bg-[#1474D4] text-white rounded-[9px]"
        >
          <Layers className="w-3.5 h-3.5 mr-1.5" />
          Sản xuất hàng loạt
        </Button>

        <Button
          size="sm"
          variant="ghost"
          onClick={onBulkDelete}
          disabled={isDeleting}
          className="h-8 text-xs font-medium text-[#FCA5A5] hover:text-white hover:bg-[#E35D5B]/20 rounded-[9px]"
        >
          <Trash2 className="w-3.5 h-3.5 mr-1" />
          {isDeleting ? 'Đang xóa...' : 'Xóa'}
        </Button>
      </div>
    </div>
  );
}
