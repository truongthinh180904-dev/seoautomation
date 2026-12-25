export const ARTICLE_STATUS_CONFIG: Record<string, { label: string; color: string; description: string }> = {
  draft: {
    label: 'Bản nháp',
    color: 'bg-[#F1F5F9] text-[#667085] border border-[#E8EDF3]',
    description: 'Bài viết đang được soạn thảo',
  },
  review: {
    label: 'Chờ duyệt',
    color: 'bg-[#EAF3FF] text-[#2583E9] border border-[#2583E9]/20',
    description: 'Bài viết đang chờ phê duyệt',
  },
  approved: {
    label: 'Đã duyệt',
    color: 'bg-[#ECFDF5] text-[#16A36A] border border-[#16A36A]/20',
    description: 'Bài viết đã được phê duyệt',
  },
  rejected: {
    label: 'Từ chối',
    color: 'bg-[#FEF2F2] text-[#E35D5B] border border-[#E35D5B]/20',
    description: 'Bài viết đã bị từ chối',
  },
  publishing: {
    label: 'Đang đăng',
    color: 'bg-[#FEF6E7] text-[#B87A14] border border-[#E9A23B]/25',
    description: 'Bài viết đang được đăng tải',
  },
  published: {
    label: 'Đã đăng',
    color: 'bg-[#ECFDF5] text-[#16A36A] border border-[#16A36A]/20',
    description: 'Bài viết đã được đăng tải thành công',
  },
  failed: {
    label: 'Lỗi',
    color: 'bg-[#FEF2F2] text-[#E35D5B] border border-[#E35D5B]/20',
    description: 'Có lỗi xảy ra trong quá trình xử lý',
  },
};
