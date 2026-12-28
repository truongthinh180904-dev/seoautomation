"use client";

import React, { useState } from 'react';
import { Search, ExternalLink, ArrowUpDown } from 'lucide-react';
import { useTopPages, SeoQueryParams } from '@/hooks/useSeoPerformance';

interface TopPagesTableProps {
  queryParams: SeoQueryParams;
}

export default function TopPagesTable({ queryParams }: TopPagesTableProps) {
  const [searchTerm, setSearchTerm] = useState('');
  const [sortBy, setSortBy] = useState<
    'clicks' | 'impressions' | 'ctr' | 'position' | 'sessions' | 'active_users' | 'engagement_rate' | 'conversions'
  >('clicks');
  const [sortDir, setSortDir] = useState<'asc' | 'desc'>('desc');

  const { data, isLoading, isError } = useTopPages({
    ...queryParams,
    search: searchTerm,
    sort_by: sortBy,
    sort_dir: sortDir,
    limit: 20,
  });

  const pages = data?.data ?? [];

  const handleSort = (
    column: 'clicks' | 'impressions' | 'ctr' | 'position' | 'sessions' | 'active_users' | 'engagement_rate' | 'conversions'
  ) => {
    if (sortBy === column) {
      setSortDir(sortDir === 'asc' ? 'desc' : 'asc');
    } else {
      setSortBy(column);
      setSortDir(column === 'position' ? 'asc' : 'desc');
    }
  };

  return (
    <div className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] p-5 space-y-4">
      {/* Header & Search */}
      <div className="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
          <h3 className="text-[15px] font-semibold text-[#172B4D]">Trang hiệu suất hàng đầu</h3>
          <p className="text-xs text-[#667085] mt-0.5">
            Tổng hợp dữ liệu kết hợp Google Search Console và Google Analytics 4
          </p>
        </div>

        <div className="relative w-full sm:w-72">
          <Search className="w-4 h-4 text-[#98A2B3] absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            placeholder="Tìm theo đường dẫn URL..."
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            className="w-full pl-9 pr-3 py-2 text-xs text-[#172B4D] placeholder:text-[#98A2B3] bg-[#F8FAFC] border border-[#E8EDF3] rounded-[9px] focus:outline-hidden focus:ring-2 focus:ring-[#2583E9]/20 focus:border-[#2583E9]"
          />
        </div>
      </div>

      {/* Table responsive container */}
      <div className="overflow-x-auto rounded-[12px] border border-[#E8EDF3]">
        <table className="w-full text-left text-xs">
          <thead className="bg-[#F8FAFC] text-[#667085] font-semibold border-b border-[#E8EDF3]">
            <tr>
              <th className="py-3 px-4">Đường dẫn trang đích</th>
              <th
                onClick={() => handleSort('clicks')}
                className="py-3 px-4 text-right cursor-pointer hover:text-[#2583E9] whitespace-nowrap"
              >
                <span className="inline-flex items-center gap-1">
                  Nhấp (GSC)
                  <ArrowUpDown className="w-3 h-3 text-[#98A2B3]" />
                </span>
              </th>
              <th
                onClick={() => handleSort('impressions')}
                className="py-3 px-4 text-right cursor-pointer hover:text-[#2583E9] whitespace-nowrap"
              >
                <span className="inline-flex items-center gap-1">
                  Hiển thị (GSC)
                  <ArrowUpDown className="w-3 h-3 text-[#98A2B3]" />
                </span>
              </th>
              <th
                onClick={() => handleSort('position')}
                className="py-3 px-4 text-right cursor-pointer hover:text-[#2583E9] whitespace-nowrap"
              >
                <span className="inline-flex items-center gap-1">
                  Vị trí TB
                  <ArrowUpDown className="w-3 h-3 text-[#98A2B3]" />
                </span>
              </th>
              <th
                onClick={() => handleSort('sessions')}
                className="py-3 px-4 text-right cursor-pointer hover:text-[#2583E9] whitespace-nowrap"
              >
                <span className="inline-flex items-center gap-1">
                  Phiên (GA4)
                  <ArrowUpDown className="w-3 h-3 text-[#98A2B3]" />
                </span>
              </th>
              <th
                onClick={() => handleSort('engagement_rate')}
                className="py-3 px-4 text-right cursor-pointer hover:text-[#2583E9] whitespace-nowrap"
              >
                <span className="inline-flex items-center gap-1">
                  Tương tác
                  <ArrowUpDown className="w-3 h-3 text-[#98A2B3]" />
                </span>
              </th>
              <th
                onClick={() => handleSort('conversions')}
                className="py-3 px-4 text-right cursor-pointer hover:text-[#2583E9] whitespace-nowrap"
              >
                <span className="inline-flex items-center gap-1">
                  Chuyển đổi
                  <ArrowUpDown className="w-3 h-3 text-[#98A2B3]" />
                </span>
              </th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#E8EDF3] font-medium text-[#667085]">
            {isLoading ? (
              [...Array(5)].map((_, i) => (
                <tr key={i} className="animate-pulse">
                  <td className="py-3 px-4">
                    <div className="h-4 bg-[#F1F5F9] rounded w-64" />
                  </td>
                  <td className="py-3 px-4 text-right">
                    <div className="h-4 bg-[#F1F5F9] rounded w-12 ml-auto" />
                  </td>
                  <td className="py-3 px-4 text-right">
                    <div className="h-4 bg-[#F1F5F9] rounded w-16 ml-auto" />
                  </td>
                  <td className="py-3 px-4 text-right">
                    <div className="h-4 bg-[#F1F5F9] rounded w-10 ml-auto" />
                  </td>
                  <td className="py-3 px-4 text-right">
                    <div className="h-4 bg-[#F1F5F9] rounded w-12 ml-auto" />
                  </td>
                  <td className="py-3 px-4 text-right">
                    <div className="h-4 bg-[#F1F5F9] rounded w-12 ml-auto" />
                  </td>
                  <td className="py-3 px-4 text-right">
                    <div className="h-4 bg-[#F1F5F9] rounded w-8 ml-auto" />
                  </td>
                </tr>
              ))
            ) : isError ? (
              <tr>
                <td colSpan={7} className="py-8 text-center text-[#E35D5B] font-medium">
                  Đã xảy ra lỗi khi tải danh sách trang.
                </td>
              </tr>
            ) : pages.length === 0 ? (
              <tr>
                <td colSpan={7} className="py-8 text-center text-[#98A2B3] font-medium">
                  Chưa có dữ liệu trang nào trong khoảng thời gian này.
                </td>
              </tr>
            ) : (
              pages.map((p, idx) => (
                <tr key={idx} className="hover:bg-[#F8FAFC] transition-colors">
                  <td className="py-3 px-4 font-semibold text-[#172B4D] max-w-sm truncate">
                    <span className="inline-flex items-center gap-1.5 group">
                      <span className="truncate">{p.page_url}</span>
                      {p.page_url.startsWith('http') && (
                        <a
                          href={p.page_url}
                          target="_blank"
                          rel="noreferrer"
                          className="opacity-0 group-hover:opacity-100 text-[#98A2B3] hover:text-[#2583E9] transition-opacity"
                        >
                          <ExternalLink className="w-3 h-3" />
                        </a>
                      )}
                    </span>
                  </td>
                  <td className="py-3 px-4 text-right font-semibold text-[#2583E9] whitespace-nowrap">
                    {p.clicks.toLocaleString()}
                  </td>
                  <td className="py-3 px-4 text-right text-[#667085] whitespace-nowrap">
                    {p.impressions.toLocaleString()}
                  </td>
                  <td className="py-3 px-4 text-right font-semibold whitespace-nowrap text-[#172B4D]">
                    {p.position > 0 ? p.position.toFixed(1) : '--'}
                  </td>
                  <td className="py-3 px-4 text-right font-semibold text-[#3895E8] whitespace-nowrap">
                    {p.sessions.toLocaleString()}
                  </td>
                  <td className="py-3 px-4 text-right whitespace-nowrap">
                    <span className="px-2 py-0.5 rounded-full font-semibold bg-[#F1F5F9] text-[#172B4D]">
                      {(p.engagement_rate * 100).toFixed(1)}%
                    </span>
                  </td>
                  <td className="py-3 px-4 text-right font-semibold text-[#16A36A] whitespace-nowrap">
                    {p.conversions > 0 ? p.conversions.toLocaleString() : '0'}
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}
