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
    <div className="fixed bottom-6 left-1/2 -translate-x-1/2 bg-slate-900/95 backdrop-blur-md text-white px-5 py-3.5 rounded-2xl shadow-2xl flex flex-wrap items-center gap-3 border border-slate-700/80 z-50 animate-in slide-in-from-bottom-6 duration-300">
      <div className="flex items-center gap-2.5 pr-2">
        <span className="flex items-center justify-center bg-blue-600 text-white font-bold px-2 py-0.5 rounded-full text-xs min-w-[22px]">
          {selectedIds.length}
        </span>
        <span className="text-xs font-semibold text-slate-200">từ khóa đã chọn</span>
        <button
          onClick={onClearSelection}
          className="text-slate-400 hover:text-white transition-colors p-1"
          title="Bỏ chọn"
        >
          <X className="w-3.5 h-3.5" />
        </button>
      </div>

      <div className="hidden sm:block w-px h-5 bg-slate-700" />

      <div className="flex flex-wrap items-center gap-2">
        <Button
          size="sm"
          variant="ghost"
          onClick={onAssignCampaign}
          className="h-8 text-xs font-semibold text-slate-200 hover:text-white hover:bg-slate-800 rounded-xl"
        >
          <Target className="w-3.5 h-3.5 mr-1.5 text-blue-400" />
          Gán Chiến dịch
        </Button>

        <Button
          size="sm"
          variant="ghost"
          onClick={onAssignCluster}
          className="h-8 text-xs font-semibold text-slate-200 hover:text-white hover:bg-slate-800 rounded-xl"
        >
          <Network className="w-3.5 h-3.5 mr-1.5 text-purple-400" />
          Gán Cụm chủ đề
        </Button>

        <Button
          size="sm"
          variant="ghost"
          onClick={onSchedule}
          className="h-8 text-xs font-semibold text-slate-200 hover:text-white hover:bg-slate-800 rounded-xl"
        >
          <CalendarClock className="w-3.5 h-3.5 mr-1.5 text-emerald-400" />
          Lập lịch đăng
        </Button>

        <Button
          size="sm"
          onClick={onBulkGenerate}
          className="h-8 text-xs font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-xl shadow-xs"
        >
          <Layers className="w-3.5 h-3.5 mr-1.5" />
          Sản xuất hàng loạt
        </Button>

        <Button
          size="sm"
          variant="ghost"
          onClick={onBulkDelete}
          disabled={isDeleting}
          className="h-8 text-xs font-semibold text-rose-400 hover:text-rose-300 hover:bg-rose-950/40 rounded-xl"
        >
          <Trash2 className="w-3.5 h-3.5 mr-1" />
          {isDeleting ? 'Đang xóa...' : 'Xóa'}
        </Button>
      </div>
    </div>
  );
}
