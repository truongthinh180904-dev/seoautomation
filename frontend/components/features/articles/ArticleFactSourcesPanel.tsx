'use client';

import React, { useState } from 'react';
import { CheckCircle2, AlertTriangle, ExternalLink, ShieldCheck, XCircle, ChevronDown, ChevronUp } from 'lucide-react';
import { cn } from '@/lib/utils';

export interface ArticleFactItem {
  id: number;
  claim_text: string;
  quote_text: string;
  source_url: string;
  source_domain?: string | null;
  source_title?: string | null;
  source_origin: 'serp' | 'gemini_search' | 'brand_verified' | string;
  verification_status: 'verified' | 'rejected' | string;
  rejection_reason?: string | null;
  verified_at?: string | null;
}

export interface FactGroundingCheck {
  passed: boolean;
  ungrounded_claims?: string[];
  verified_facts_count?: number;
  checked_at?: string;
}

interface ArticleFactSourcesPanelProps {
  facts?: ArticleFactItem[];
  missingDataNotices?: string[];
  factGroundingCheck?: FactGroundingCheck | null;
}

function originLabel(origin: string): string {
  if (origin === 'gemini_search') return 'Nguồn độc lập (Gemini)';
  if (origin === 'brand_verified') return 'Doanh nghiệp xác minh';
  return 'Top 10 SERP';
}

export function ArticleFactSourcesPanel({
  facts = [],
  missingDataNotices = [],
  factGroundingCheck,
}: ArticleFactSourcesPanelProps) {
  const [isExpanded, setIsExpanded] = useState(false);
  const [showRejected, setShowRejected] = useState(false);

  const verifiedFacts = facts.filter((f) => f.verification_status === 'verified');
  const rejectedFacts = facts.filter((f) => f.verification_status !== 'verified');
  const hasUngrounded = factGroundingCheck && factGroundingCheck.passed === false;
  const hasMissing = missingDataNotices.length > 0;

  if (facts.length === 0 && !hasMissing && !hasUngrounded) {
    return null;
  }

  return (
    <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <button
          type="button"
          onClick={() => setIsExpanded((prev) => !prev)}
          aria-expanded={isExpanded}
          className="flex flex-1 flex-wrap items-center gap-2 text-left cursor-pointer group"
        >
          <ShieldCheck className="h-4 w-4 text-[#2583E9] shrink-0" />
          <h3 className="text-sm font-semibold text-[#172B4D] group-hover:text-[#2583E9] transition-colors">
            Nguồn dữ kiện đã kiểm chứng (article_facts)
          </h3>
          <span className="rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">
            {verifiedFacts.length} đã xác minh
          </span>
          {hasUngrounded && (
            <span className="rounded-full bg-red-50 border border-red-200 px-2.5 py-0.5 text-[11px] font-semibold text-red-700">
              {factGroundingCheck?.ungrounded_claims?.length ?? 0} thiếu căn cứ
            </span>
          )}
          {hasMissing && (
            <span className="rounded-full bg-amber-50 border border-amber-200 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800">
              {missingDataNotices.length} thiếu dữ liệu
            </span>
          )}
        </button>

        <div className="flex items-center gap-2">
          {isExpanded && rejectedFacts.length > 0 && (
            <button
              type="button"
              onClick={() => setShowRejected((prev) => !prev)}
              className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-700 hover:bg-slate-200 transition-colors cursor-pointer"
            >
              {rejectedFacts.length} đã loại
              {showRejected ? <ChevronUp className="h-3 w-3" /> : <ChevronDown className="h-3 w-3" />}
            </button>
          )}
          <button
            type="button"
            onClick={() => setIsExpanded((prev) => !prev)}
            className="inline-flex items-center gap-1 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-2.5 py-1 text-xs font-medium text-[#475467] hover:bg-[#F1F5F9] transition-colors cursor-pointer"
          >
            {isExpanded ? (
              <>
                Thu gọn
                <ChevronUp className="h-3.5 w-3.5" />
              </>
            ) : (
              <>
                Mở rộng
                <ChevronDown className="h-3.5 w-3.5" />
              </>
            )}
          </button>
        </div>
      </div>

      {isExpanded && (
        <div className="mt-3 space-y-3">
          {hasUngrounded && (
            <div className="rounded-xl border border-red-200 bg-red-50/70 p-3.5 text-xs text-red-800 space-y-1.5">
              <div className="flex items-center gap-1.5 font-semibold">
                <XCircle className="h-4 w-4 shrink-0 text-red-600" />
                <span>
                  Chặn đăng: Phát hiện {factGroundingCheck?.ungrounded_claims?.length ?? 0} số liệu/khẳng định chưa có căn cứ trong bài viết
                </span>
              </div>
              {factGroundingCheck?.ungrounded_claims && factGroundingCheck.ungrounded_claims.length > 0 && (
                <ul className="list-disc pl-5 space-y-1 text-[11px]">
                  {factGroundingCheck.ungrounded_claims.map((claim, idx) => (
                    <li key={idx}>{claim}</li>
                  ))}
                </ul>
              )}
            </div>
          )}

          {hasMissing && (
            <div className="rounded-xl border border-amber-200 bg-amber-50/70 p-3.5 text-xs text-amber-900 space-y-1.5">
              <div className="flex items-center gap-1.5 font-semibold">
                <AlertTriangle className="h-4 w-4 shrink-0 text-amber-600" />
                <span>Dữ liệu còn thiếu cần bổ sung</span>
              </div>
              <ul className="list-disc pl-5 space-y-1 text-[11px]">
                {missingDataNotices.map((notice, idx) => (
                  <li key={idx}>{notice}</li>
                ))}
              </ul>
            </div>
          )}

          {verifiedFacts.length > 0 && (
            <div className="space-y-2.5">
              {verifiedFacts.map((fact) => (
                <div
                  key={fact.id}
                  className="rounded-xl border border-[#E8EDF3] bg-[#F8FAFC] p-3.5 text-xs space-y-1.5"
                >
                  <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="flex items-start gap-2 min-w-0">
                      <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600 mt-0.5" />
                      <p className="font-semibold text-[#172B4D] leading-snug">{fact.claim_text}</p>
                    </div>
                    <span className="shrink-0 rounded-full bg-white border border-[#E2E8F0] px-2 py-0.5 text-[10px] font-medium text-[#475467]">
                      {originLabel(fact.source_origin)}
                    </span>
                  </div>

                  <blockquote className="border-l-2 border-emerald-400 pl-3 text-[11px] italic text-[#475467]">
                    &ldquo;{fact.quote_text}&rdquo;
                  </blockquote>

                  <div className="flex flex-wrap items-center gap-2 pt-0.5 text-[11px] text-[#667085]">
                    <span>Nguồn:</span>
                    {fact.source_url.startsWith('http') ? (
                      <a
                        href={fact.source_url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex items-center gap-1 font-medium text-[#2583E9] hover:underline break-all"
                      >
                        {fact.source_title || fact.source_domain || fact.source_url}
                        <ExternalLink className="h-3 w-3 shrink-0" />
                      </a>
                    ) : (
                      <span className="font-medium text-[#344054]">
                        {fact.source_title || fact.source_domain || fact.source_url}
                      </span>
                    )}
                  </div>
                </div>
              ))}
            </div>
          )}

          {showRejected && rejectedFacts.length > 0 && (
            <div className="space-y-2 pt-2 border-t border-[#E8EDF3]">
              <p className="text-[11px] font-semibold text-slate-600">
                Dữ kiện đã bị loại khi kiểm chứng ({rejectedFacts.length})
              </p>
              {rejectedFacts.map((fact) => (
                <div
                  key={fact.id}
                  className={cn(
                    'rounded-xl border border-red-100 bg-red-50/40 p-3 text-xs space-y-1'
                  )}
                >
                  <div className="flex items-start justify-between gap-2">
                    <span className="font-medium text-slate-800">{fact.claim_text}</span>
                    {fact.rejection_reason && (
                      <span className="shrink-0 rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-semibold text-red-700">
                        {fact.rejection_reason}
                      </span>
                    )}
                  </div>
                  <p className="text-[11px] text-slate-500 truncate">Nguồn: {fact.source_url}</p>
                </div>
              ))}
            </div>
          )}
        </div>
      )}
    </div>
  );
}
