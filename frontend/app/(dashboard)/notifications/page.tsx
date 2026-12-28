"use client";

import { Bell, Loader2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useNotificationActions, useNotifications } from '@/hooks/useNotifications';

export default function NotificationsPage() {
  const { data, isLoading } = useNotifications(false);
  const actions = useNotificationActions();
  const notifications = data?.data ?? [];

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-[#172B4D]">Notifications</h1>
        <p className="mt-1 text-sm text-[#667085]">Email, Telegram và dashboard notifications thay cho Zalo OA.</p>
      </div>

      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex items-start gap-4 border-b border-[#E8EDF3] pb-5">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
            <Bell className="h-5 w-5" />
          </div>
          <div>
            <h2 className="text-[15px] font-semibold text-[#172B4D]">Notification system is enabled</h2>
            <p className="mt-1 max-w-2xl text-sm leading-6 text-[#667085]">Backend ghi notification generic và gửi qua email/Telegram nếu bật env tương ứng.</p>
          </div>
        </div>

        {isLoading ? (
          <div className="flex h-40 items-center justify-center">
            <Loader2 className="h-7 w-7 animate-spin text-[#2583E9]" />
          </div>
        ) : notifications.length === 0 ? (
          <div className="py-10 text-center text-sm font-medium text-[#98A2B3]">Chưa có notification.</div>
        ) : (
          <div className="divide-y divide-[#E8EDF3]">
            {notifications.map((notification) => (
              <div key={notification.id} className="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <div className="flex items-center gap-2">
                    <span className="rounded-full bg-[#F1F5F9] px-2.5 py-0.5 text-xs font-medium text-[#667085]">{notification.channel}</span>
                    {!notification.read_at && <span className="rounded-full bg-[#EAF3FF] px-2.5 py-0.5 text-xs font-semibold text-[#2583E9]">unread</span>}
                  </div>
                  <h2 className="mt-2 text-sm font-semibold text-[#172B4D]">{notification.subject || notification.type}</h2>
                  {notification.message && <p className="mt-1 line-clamp-2 text-sm text-[#667085]">{notification.message}</p>}
                </div>
                {!notification.read_at && (
                  <Button variant="outline" size="sm" onClick={() => actions.markRead.mutate(notification.id)}>
                    Mark read
                  </Button>
                )}
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
