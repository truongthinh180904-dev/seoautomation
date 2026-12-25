"use client";

import React, { useState } from 'react';
import { Search, ArrowUpDown } from 'lucide-react';
import { useTopQueries, SeoQueryParams } from '@/hooks/useSeoPerformance';

interface TopQueriesTableProps {
  queryParams: SeoQueryParams;
}

export default function TopQueriesTable({ queryParams }: TopQueriesTableProps) {
  const [searchTerm, setSearchTerm] = useState('');
  const [sortBy, setSortBy] = useState<'clicks' | 'impressions' | 'ctr' | 'position'>('clicks');
  const [sortDir, setSortDir] = useState<'asc' | 'desc'>('desc');

  const { data, isLoading, isError } = useTopQueries({
    ...queryParams,
    search: searchTerm,
    sort_by: sortBy,
    sort_dir: sortDir,
    limit: 20,
  });

  const queries = data?.data ?? [];

  const handleSort = (column: 'clicks' | 'impressions' | 'ctr' | 'position') => {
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
          <h3 className="text-[15px] font-semibold text-[#172B4D]">Từ khóa tìm kiếm hàng đầu</h3>
          <p className="text-xs text-[#667085] mt-0.5">
            Dữ liệu truy vấn trực tiếp từ Google Search Console
          </p>
        </div>

        <div className="relative w-full sm:w-64">
          <Search className="w-4 h-4 text-[#98A2B3] absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            placeholder="Tìm kiếm từ khóa..."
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
              <th className="py-3 px-4">Từ khóa (Search Query)</th>
              <th
                onClick={() => handleSort('clicks')}
                className="py-3 px-4 text-right cursor-pointer hover:text-[#2583E9] whitespace-nowrap"
              >
                <span className="inline-flex items-center gap-1">
                  Lượt nhấp
                  <ArrowUpDown className="w-3 h-3 text-[#98A2B3]" />
                </span>
              </th>
              <th
                onClick={() => handleSort('impressions')}
                className="py-3 px-4 text-right cursor-pointer hover:text-[#2583E9] whitespace-nowrap"
              >
                <span className="inline-flex items-center gap-1">
                  Lượt hiển thị
                  <ArrowUpDown className="w-3 h-3 text-[#98A2B3]" />
                </span>
              </th>
              <th
                onClick={() => handleSort('ctr')}
                className="py-3 px-4 text-right cursor-pointer hover:text-[#2583E9] whitespace-nowrap"
              >
                <span className="inline-flex items-center gap-1">
                  CTR (%)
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
            </tr>
          </thead>
          <tbody className="divide-y divide-[#E8EDF3] font-medium text-[#667085]">
            {isLoading ? (
              [...Array(5)].map((_, i) => (
                <tr key={i} className="animate-pulse">
                  <td className="py-3 px-4">
                    <div className="h-4 bg-[#F1F5F9] rounded w-48" />
                  </td>
                  <td className="py-3 px-4 text-right">
                    <div className="h-4 bg-[#F1F5F9] rounded w-12 ml-auto" />
                  </td>
                  <td className="py-3 px-4 text-right">
                    <div className="h-4 bg-[#F1F5F9] rounded w-16 ml-auto" />
                  </td>
                  <td className="py-3 px-4 text-right">
                    <div className="h-4 bg-[#F1F5F9] rounded w-12 ml-auto" />
                  </td>
                  <td className="py-3 px-4 text-right">
                    <div className="h-4 bg-[#F1F5F9] rounded w-10 ml-auto" />
                  </td>
                </tr>
              ))
            ) : isError ? (
              <tr>
                <td colSpan={5} className="py-8 text-center text-[#E35D5B] font-medium">
                  Đã xảy ra lỗi khi tải danh sách từ khóa.
                </td>
              </tr>
            ) : queries.length === 0 ? (
              <tr>
                <td colSpan={5} className="py-8 text-center text-[#98A2B3] font-medium">
                  Không tìm thấy từ khóa nào trong khoảng thời gian này.
                </td>
              </tr>
            ) : (
              queries.map((q, idx) => (
                <tr key={idx} className="hover:bg-[#F8FAFC] transition-colors">
                  <td className="py-3 px-4 font-semibold text-[#172B4D] max-w-xs truncate">
                    {q.query}
                  </td>
                  <td className="py-3 px-4 text-right font-semibold text-[#2583E9] whitespace-nowrap">
                    {q.clicks.toLocaleString()}
                  </td>
                  <td className="py-3 px-4 text-right text-[#667085] whitespace-nowrap">
                    {q.impressions.toLocaleString()}
                  </td>
                  <td className="py-3 px-4 text-right whitespace-nowrap">
                    <span className="px-2 py-0.5 rounded-full font-semibold bg-[#F1F5F9] text-[#172B4D]">
                      {(q.ctr * 100).toFixed(2)}%
                    </span>
                  </td>
                  <td className="py-3 px-4 text-right font-semibold whitespace-nowrap text-[#172B4D]">
                    {q.position.toFixed(1)}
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
