import React from 'react';

const PIPELINE_STEPS = [
  { key: 'serp_research',        label: 'SERP Research',        icon: '🔍', queue: 'ai-research' },
  { key: 'competitor_analysis',  label: 'Đối thủ',              icon: '🕵️', queue: 'ai-research' },
  { key: 'content_analysis',     label: 'Phân tích nội dung',   icon: '📊', queue: 'ai-research' },
  { key: 'outline',              label: 'Dàn ý AI',             icon: '📝', queue: 'ai-writing' },
  { key: 'writing',              label: 'Viết bài AI',          icon: '✍️', queue: 'ai-writing' },
  { key: 'seo_optimization',     label: 'Tối ưu SEO',           icon: '🎯', queue: 'ai-writing' },
  { key: 'internal_linking',     label: 'Link nội bộ',          icon: '🔗', queue: 'ai-writing' },
  { key: 'qa_validation',        label: 'QA Kiểm tra',          icon: '✅', queue: 'ai-writing' },
  { key: 'publishing',           label: 'Đăng WordPress',       icon: '🚀', queue: 'publishing' },
];

const QUEUE_STYLES: Record<string, { circle: string; dot: string; badge: string }> = {
  'ai-research': {
    circle: 'bg-[#EAF3FF] border-[#2583E9]/25 text-[#2583E9]',
    dot: 'bg-[#3895E8]',
    badge: 'bg-[#EAF3FF] text-[#2583E9]',
  },
  'ai-writing': {
    circle: 'bg-[#2583E9] border-[#2583E9] text-white',
    dot: 'bg-[#2583E9]',
    badge: 'bg-[#F8FAFC] text-[#172B4D] border border-[#E8EDF3]',
  },
  'publishing': {
    circle: 'bg-[#ECFDF5] border-[#16A36A]/25 text-[#16A36A]',
    dot: 'bg-[#16A36A]',
    badge: 'bg-[#ECFDF5] text-[#16A36A]',
  },
};

export default function AgentPipelineView() {
  return (
    <div className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] p-6">
      <h2 className="text-base font-semibold text-[#172B4D] mb-6">AI Pipeline — Luồng xử lý Agent</h2>

      <div className="flex items-center gap-0 overflow-x-auto pb-2">
        {PIPELINE_STEPS.map((step, idx) => {
          const style = QUEUE_STYLES[step.queue] || {
            circle: 'bg-[#F8FAFC] border-[#E8EDF3] text-[#667085]',
            dot: 'bg-[#98A2B3]',
            badge: 'bg-[#F8FAFC] text-[#667085]',
          };
          const isLast = idx === PIPELINE_STEPS.length - 1;

          return (
            <React.Fragment key={step.key}>
              <div className="flex flex-col items-center gap-2 min-w-[100px]">
                <div className={`w-11 h-11 rounded-full border ${style.circle} flex items-center justify-center text-lg`}>
                  {step.icon}
                </div>
                <span className="text-xs font-semibold text-[#172B4D] text-center leading-tight max-w-[90px]">{step.label}</span>
                <span className={`text-[10px] font-mono px-2 py-0.5 rounded-full ${style.badge}`}>{step.queue}</span>
              </div>
              {!isLast && (
                <div className="flex-shrink-0 w-8 flex items-start pt-4">
                  <div className="w-full h-0.5 bg-[#E8EDF3]"></div>
                  <div className="text-[#98A2B3] -ml-1 text-[10px] leading-none -mt-1">▶</div>
                </div>
              )}
            </React.Fragment>
          );
        })}
      </div>

      <div className="mt-6 flex flex-wrap items-center gap-6 text-xs font-medium text-[#667085] border-t border-[#E8EDF3] pt-4">
        <span className="flex items-center gap-2">
          <span className="w-2.5 h-2.5 rounded-full bg-[#3895E8] inline-block"></span>
          Queue: ai-research
        </span>
        <span className="flex items-center gap-2">
          <span className="w-2.5 h-2.5 rounded-full bg-[#2583E9] inline-block"></span>
          Queue: ai-writing
        </span>
        <span className="flex items-center gap-2">
          <span className="w-2.5 h-2.5 rounded-full bg-[#16A36A] inline-block"></span>
          Queue: publishing
        </span>
      </div>
    </div>
  );
}
