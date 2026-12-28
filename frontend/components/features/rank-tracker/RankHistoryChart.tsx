'use client';

import React from 'react';
import {
  ResponsiveContainer,
  LineChart,
  Line,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
} from 'recharts';
import { RankTrackingHistoryPoint, TrackedKeywordItem } from '@/hooks/useRankTracker';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { TrendingUp, TrendingDown, Minus, ExternalLink } from 'lucide-react';

interface RankHistoryChartProps {
  keyword: TrackedKeywordItem;
  historyData: RankTrackingHistoryPoint[];
  isLoading?: boolean;
}

interface TooltipPayloadItem {
  value?: number | string | null;
  name?: string;
  payload?: {
    check_date: string;
    position: number | null;
    found_url: string | null;
  };
}

interface CustomTooltipProps {
  active?: boolean;
  payload?: TooltipPayloadItem[];
  label?: string;
}

function CustomChartTooltip({ active, payload }: CustomTooltipProps) {
  if (!active || !payload?.length) return null;

  const point = payload[0]?.payload;
  if (!point) return null;

  return (
    <div className="bg-white border border-[#E8EDF3] rounded-[12px] shadow-[0_4px_12px_rgba(16,24,40,0.08)] p-3 text-xs min-w-[200px]">
      <div className="font-semibold text-[#172B4D] border-b border-[#E8EDF3] pb-1.5 mb-1.5 flex justify-between items-center">
        <span>{point.check_date}</span>
        <Badge
          variant="outline"
          className={
            point.position && point.position <= 10
              ? 'bg-[#ECFDF5] text-[#16A36A] border-[#A7F3D0] font-semibold'
              : 'bg-[#F8FAFC] text-[#172B4D] border-[#E8EDF3] font-medium'
          }
        >
          {point.position ? `Hạng #${point.position}` : 'Ngoài Top 100'}
        </Badge>
      </div>
      {point.found_url && (
        <div className="text-[#667085] truncate max-w-[240px]">
          <span className="font-medium text-[#172B4D]">URL:</span> {point.found_url}
        </div>
      )}
    </div>
  );
}

export default function RankHistoryChart({
  keyword,
  historyData,
  isLoading,
}: RankHistoryChartProps) {
  const [mounted, setMounted] = React.useState(false);

  React.useEffect(() => {
    setMounted(true);
  }, []);

  const chartPoints = historyData.map((item) => ({
    check_date: item.check_date,
    position: item.position ?? null,
    found_url: item.found_url,
  }));

  const delta = keyword.delta_rank;

  return (
    <Card>
      <CardHeader className="pb-3 border-b border-[#E8EDF3]">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
          <div>
            <div className="flex items-center gap-2">
              <CardTitle className="text-base font-semibold text-[#172B4D]">
                {keyword.keyword}
              </CardTitle>
              <Badge variant="secondary" className="text-[11px] uppercase font-medium">
                {keyword.device} • {keyword.country}
              </Badge>
            </div>
            <CardDescription className="text-xs text-[#667085] mt-1 flex items-center gap-1.5">
              <span>Mục tiêu:</span>
              {keyword.target_url ? (
                <a
                  href={keyword.target_url}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="text-[#2583E9] hover:text-[#1474D4] hover:underline flex items-center gap-1 truncate max-w-sm"
                >
                  {keyword.target_url}
                  <ExternalLink className="w-3 h-3 inline" />
                </a>
              ) : (
                <span className="italic text-[#98A2B3]">Toàn bộ domain</span>
              )}
            </CardDescription>
          </div>

          <div className="flex items-center gap-3">
            <div className="text-right">
              <div className="text-xs text-[#667085] font-medium">Hiện tại</div>
              <div className="text-xl font-semibold text-[#172B4D]">
                {keyword.current_position ? `#${keyword.current_position}` : '>100'}
              </div>
            </div>

            <div className="text-right pl-3 border-l border-[#E8EDF3]">
              <div className="text-xs text-[#667085] font-medium">Biến động</div>
              <div className="flex items-center justify-end font-semibold text-sm">
                {delta !== null && delta > 0 && (
                  <span className="text-[#16A36A] flex items-center">
                    <TrendingUp className="w-4 h-4 mr-0.5" />
                    +{delta}
                  </span>
                )}
                {delta !== null && delta < 0 && (
                  <span className="text-[#E35D5B] flex items-center">
                    <TrendingDown className="w-4 h-4 mr-0.5" />
                    {delta}
                  </span>
                )}
                {(delta === 0 || delta === null) && (
                  <span className="text-[#98A2B3] flex items-center">
                    <Minus className="w-4 h-4 mr-0.5" />0
                  </span>
                )}
              </div>
            </div>
          </div>
        </div>
      </CardHeader>

      <CardContent className="pt-4">
        {isLoading ? (
          <div className="h-64 bg-[#F8FAFC] rounded-[12px] animate-pulse flex items-center justify-center text-[#98A2B3] text-sm">
            Đang tải dữ liệu biểu đồ...
          </div>
        ) : chartPoints.length === 0 ? (
          <div className="h-64 flex flex-col items-center justify-center text-center p-6 border border-dashed border-[#D5E0EC] rounded-[12px] bg-[#F8FAFC]">
            <p className="text-sm font-semibold text-[#172B4D]">
              Chưa có dữ liệu lịch sử cho từ khóa này.
            </p>
            <p className="text-xs text-[#667085] mt-1 max-w-sm">
              Hệ thống sẽ tự động cập nhật vị trí hàng ngày hoặc bạn có thể bấm &quot;Làm mới&quot;
              để kiểm tra ngay lập tức.
            </p>
          </div>
        ) : (
          <div className="w-full h-64 min-h-[240px]">
            {mounted && (
            <ResponsiveContainer width="100%" height="100%" minWidth={0} minHeight={240}>
              <LineChart
                data={chartPoints}
                margin={{ top: 10, right: 20, left: -10, bottom: 0 }}
              >
                <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#E8EDF3" />
                <XAxis
                  dataKey="check_date"
                  tickLine={false}
                  axisLine={{ stroke: '#E8EDF3' }}
                  tick={{ fill: '#667085', fontSize: 11 }}
                  dy={5}
                />
                <YAxis
                  reversed={true}
                  domain={[1, 100]}
                  tickLine={false}
                  axisLine={{ stroke: '#E8EDF3' }}
                  tick={{ fill: '#667085', fontSize: 11 }}
                  tickFormatter={(val: number) => `#${val}`}
                />
                <Tooltip content={<CustomChartTooltip />} />
                <Line
                  type="monotone"
                  dataKey="position"
                  stroke="#2583E9"
                  strokeWidth={2.5}
                  dot={{ r: 4, fill: '#2583E9', strokeWidth: 2, stroke: '#FFFFFF' }}
                  activeDot={{ r: 6, fill: '#1474D4' }}
                  connectNulls={false}
                />
              </LineChart>
            </ResponsiveContainer>
            )}
          </div>
        )}
      </CardContent>
    </Card>
  );
}
