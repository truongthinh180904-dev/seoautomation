'use client';

import React, { useEffect, useRef, useState } from 'react';
import { ChatMessage, ChatMessageItem } from './ChatMessageItem';
import { QuickPromptPills } from './QuickPromptPills';
import { Sparkles, ArrowDown, Bot, ShieldCheck, Zap, Search, PenTool, CheckCircle2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

interface ChatMessageListProps {
  messages: ChatMessage[];
  isLoading?: boolean;
  userName?: string;
  websiteName?: string;
  conversationId?: string;
  onSelectPrompt?: (prompt: string) => void;
  onApproveAction?: (actionId?: string) => void;
  onRejectAction?: (actionId?: string) => void;
  className?: string;
}

export function ChatMessageList({
  messages,
  isLoading = false,
  userName = 'Bạn',
  websiteName,
  conversationId,
  onSelectPrompt,
  onApproveAction,
  onRejectAction,
  className,
}: ChatMessageListProps) {
  const bottomRef = useRef<HTMLDivElement>(null);
  const containerRef = useRef<HTMLDivElement>(null);
  const [showScrollBottom, setShowScrollBottom] = useState(false);
  const isNearBottomRef = useRef(true);
  const prevConvIdRef = useRef<string | undefined>(conversationId);
  const prevMessagesCountRef = useRef(messages.length);

  // Cuộn TỨC THÌ xuống tin nhắn mới nhất khi chuyển cuộc trò chuyện hoặc mở tab (chuẩn ChatGPT/Gemini, không chạy trượt từ trên xuống)
  useEffect(() => {
    if (containerRef.current) {
      containerRef.current.scrollTop = containerRef.current.scrollHeight;
      isNearBottomRef.current = true;
      setShowScrollBottom(false);
    }
    prevConvIdRef.current = conversationId;
    prevMessagesCountRef.current = messages.length;
  }, [conversationId]);

  // Tự động ghim đáy mượt mà khi có tin nhắn mới hoặc bot đang phản hồi
  useEffect(() => {
    // Nếu vừa đổi cuộc hội thoại thì effect trên đã xử lý ghim đáy tức thì
    if (prevConvIdRef.current !== conversationId) {
      return;
    }

    if (containerRef.current) {
      // Nếu người dùng đang ở đáy thì bám theo nội dung mới, không làm gián đoạn nếu họ đang cuộn lên đọc lịch sử
      if (isNearBottomRef.current) {
        containerRef.current.scrollTo({
          top: containerRef.current.scrollHeight,
          behavior: prevMessagesCountRef.current !== messages.length ? 'smooth' : 'auto',
        });
      }
    }
    prevMessagesCountRef.current = messages.length;
  }, [messages, isLoading, conversationId]);

  // Handle user scroll to toggle the "Scroll to Bottom" floating button
  const handleScroll = () => {
    if (!containerRef.current) return;
    const { scrollTop, scrollHeight, clientHeight } = containerRef.current;
    const isScrolledUp = scrollHeight - scrollTop - clientHeight > 100;
    isNearBottomRef.current = !isScrolledUp;
    setShowScrollBottom(isScrolledUp);
  };

  const scrollToBottom = () => {
    if (containerRef.current) {
      containerRef.current.scrollTo({
        top: containerRef.current.scrollHeight,
        behavior: 'smooth',
      });
      isNearBottomRef.current = true;
      setShowScrollBottom(false);
    }
  };

  return (
    <div className={cn('relative flex-1 overflow-hidden', className)}>
      <div
        ref={containerRef}
        onScroll={handleScroll}
        className="h-full overflow-y-auto px-4 py-4 md:px-6 md:py-6 space-y-4"
      >
        {/* Empty State / Welcome Screen */}
        {messages.length === 0 ? (
          <div className="flex min-h-[70vh] flex-col items-center justify-center text-center max-w-2xl mx-auto px-4 py-8">
            <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-[14px] bg-white p-2 shadow-[0_1px_2px_rgba(16,24,40,0.03)] border border-[#E8EDF3] overflow-hidden">
              <img src="/logo.png" alt="Aura Logo" className="h-full w-full object-contain" />
            </div>

            <h2 className="text-xl md:text-2xl font-semibold tracking-tight text-[#172B4D]">
              Aura SEO Assistant
            </h2>
            <p className="mt-2 text-sm text-[#667085] leading-relaxed">
              Trung tâm điều hành AI SEO & Tự động hóa nội dung đa phương thức.
              {websiteName && (
                <span className="block mt-1 font-medium text-[#2583E9]">
                  Website đang kết nối: <u>{websiteName}</u>
                </span>
              )}
            </p>

            {/* Capability Feature Cards */}
            <div className="mt-8 grid grid-cols-1 sm:grid-cols-2 gap-3 w-full text-left">
              <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-3.5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] hover:border-[#2583E9]/40 transition-colors">
                <div className="flex items-center gap-2 font-semibold text-xs text-[#172B4D] mb-1">
                  <div className="p-1.5 rounded-[8px] bg-[#EAF3FF] text-[#2583E9]">
                    <Search className="h-3.5 w-3.5" />
                  </div>
                  Nghiên cứu & Đối thủ Top 10
                </div>
                <p className="text-xs text-[#667085]">
                  Phân tích Top 10 SERP đối thủ, lấy #1 làm chuẩn mật độ LSI và cấu trúc heading.
                </p>
              </div>

              <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-3.5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] hover:border-[#2583E9]/40 transition-colors">
                <div className="flex items-center gap-2 font-semibold text-xs text-[#172B4D] mb-1">
                  <div className="p-1.5 rounded-[8px] bg-[#EAF3FF] text-[#3895E8]">
                    <PenTool className="h-3.5 w-3.5" />
                  </div>
                  Viết bài & Xử lý ảnh Vision
                </div>
                <p className="text-xs text-[#667085]">
                  Đọc hiểu ảnh đính kèm bằng Vision AI, tự động ghim vào H2/H3 kèm nén WebP &lt;150KB.
                </p>
              </div>

              <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-3.5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] hover:border-[#2583E9]/40 transition-colors">
                <div className="flex items-center gap-2 font-semibold text-xs text-[#172B4D] mb-1">
                  <div className="p-1.5 rounded-[8px] bg-[#ECFDF5] text-[#16A36A]">
                    <CheckCircle2 className="h-3.5 w-3.5" />
                  </div>
                  Chấm điểm SEO 100 Điểm
                </div>
                <p className="text-xs text-[#667085]">
                  Đánh giá toàn diện 100 tiêu chí SEO on-page không tốn credit, gợi ý internal link SILO.
                </p>
              </div>

              <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-3.5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] hover:border-[#2583E9]/40 transition-colors">
                <div className="flex items-center gap-2 font-semibold text-xs text-[#172B4D] mb-1">
                  <div className="p-1.5 rounded-[8px] bg-[#FEF6E7] text-[#E9A23B]">
                    <ShieldCheck className="h-3.5 w-3.5" />
                  </div>
                  Human-in-the-Loop Gate
                </div>
                <p className="text-xs text-[#667085]">
                  Bắt buộc xác nhận trước khi đăng WordPress hoặc trừ lượng lớn Credit.
                </p>
              </div>
            </div>

            {/* Quick Prompt Starters */}
            {onSelectPrompt && (
              <div className="mt-8 w-full">
                <p className="text-xs font-semibold text-[#667085] uppercase tracking-wider mb-2.5">
                  Gợi ý câu lệnh nhanh
                </p>
                <QuickPromptPills onSelectPrompt={onSelectPrompt} />
              </div>
            )}
          </div>
        ) : (
          <div className="flex flex-col space-y-2">
            {messages.map((message) => (
              <ChatMessageItem
                key={message.uuid || message.id}
                message={message}
                userName={userName}
                onApproveAction={onApproveAction}
                onRejectAction={onRejectAction}
              />
            ))}

            {/* Typing / Loading indicator with Skeleton Blocks */}
            {isLoading && (
              <div className="flex w-full gap-3 py-3 items-start animate-in fade-in-50 duration-300">
                {/* AI Avatar with user's logo */}
                <div className="shrink-0 pt-0.5">
                  <div className="flex h-8 w-8 items-center justify-center rounded-full border border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)] overflow-hidden">
                    <img src="/logo.png" alt="Aura Logo" className="h-full w-full object-contain p-0.5" />
                  </div>
                </div>

                {/* Skeleton Loading Blocks Card */}
                <div className="w-full max-w-lg rounded-[14px] rounded-tl-[4px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)] space-y-3">
                  <div className="flex items-center gap-2 text-xs">
                    <span className="relative flex h-2 w-2">
                      <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-[#2583E9] opacity-60" />
                      <span className="relative inline-flex h-2 w-2 rounded-full bg-[#2583E9]" />
                    </span>
                    <span className="font-semibold text-[#172B4D]">
                      Aura đang suy nghĩ & phân tích SEO...
                    </span>
                  </div>

                  {/* Shimmering Skeleton Lines */}
                  <div className="space-y-2 pt-0.5">
                    <div className="h-3 w-4/5 rounded-md bg-[#F1F5F9] animate-pulse" />
                    <div className="h-3 w-full rounded-md bg-[#F1F5F9] animate-pulse [animation-delay:150ms]" />
                    <div className="h-3 w-3/5 rounded-md bg-[#F1F5F9] animate-pulse [animation-delay:300ms]" />
                  </div>

                  {/* Micro Skeleton Badges */}
                  <div className="flex items-center gap-2 pt-1 border-t border-[#E8EDF3]">
                    <div className="h-5 w-24 rounded-full bg-[#F8FAFC] animate-pulse" />
                    <div className="h-5 w-32 rounded-full bg-[#F8FAFC] animate-pulse [animation-delay:200ms]" />
                  </div>
                </div>
              </div>
            )}

            <div ref={bottomRef} className="h-2" />
          </div>
        )}
      </div>

      {/* Floating Scroll to Bottom Button */}
      {showScrollBottom && (
        <Button
          type="button"
          variant="outline"
          size="icon-sm"
          onClick={scrollToBottom}
          className="absolute bottom-4 right-6 shadow-[0_2px_8px_rgba(16,24,40,0.08)] rounded-full bg-white border-[#E8EDF3] text-[#172B4D] hover:bg-[#F8FAFC] z-20"
          title="Cuộn xuống tin nhắn mới nhất"
        >
          <ArrowDown className="h-4 w-4" />
          <span className="sr-only">Scroll to bottom</span>
        </Button>
      )}
    </div>
  );
}
