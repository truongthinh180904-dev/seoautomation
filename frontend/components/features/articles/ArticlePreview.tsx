import React, { useMemo } from 'react';
import ArticlePipelineStatus from './ArticlePipelineStatus';
import ArticleGeneratingState from './ArticleGeneratingState';
import { ensureRenderableHtml } from '@/lib/utils/html';

interface ArticlePreviewProps {
  article: Article;
}

export default function ArticlePreview({ article }: ArticlePreviewProps) {
  const quality = article.quality_report;

  const sanitizedContent = useMemo(() => {
    return ensureRenderableHtml(article.content || '').trim();
  }, [article.content]);

  const hasContent = sanitizedContent.length > 0;

  return (
    <div className="grid grid-cols-1 gap-6 lg:grid-cols-[1fr_320px]">
      <div className="bg-white rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] border border-[#E8EDF3] overflow-hidden">
        <div className="p-6 border-b border-[#E8EDF3] bg-[#F8FAFC]">
          <div className="flex flex-wrap gap-3 items-center justify-between mb-4">
            <h1 className="text-2xl font-semibold text-[#172B4D] tracking-tight">{article.title || 'Untitled Article'}</h1>
            <div className="flex gap-2">
              <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-[#EAF3FF] text-[#2583E9]">
                SEO Score: {article.seo_score ?? 'N/A'}
              </span>
              <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-white text-[#667085] border border-[#E8EDF3]">
                Word Count: {article.word_count ?? 0}
              </span>
            </div>
          </div>
          
          <div className="text-sm text-[#667085] mb-2">
            <strong className="text-[#172B4D]">Keyword:</strong> {article.keyword?.keyword || 'N/A'}
          </div>
          
          {article.seo_description && (
            <div className="text-sm text-[#667085]">
              <strong className="text-[#172B4D]">Meta Description:</strong> {article.seo_description}
            </div>
          )}
        </div>
        
        {hasContent ? (
          <div
            className="p-8 font-sans prose prose-slate max-w-none prose-headings:font-semibold prose-headings:text-[#172B4D] prose-a:text-[#2583E9] prose-p:leading-8 prose-p:text-[#172B4D]/90 [&_figure]:my-6 [&_figure_img]:mx-auto [&_figure_img]:max-h-[520px] [&_figure_img]:w-auto [&_figure_img]:rounded-lg [&_figure_img]:object-contain [&_figcaption]:mt-2 [&_figcaption]:text-center [&_figcaption]:text-xs [&_figcaption]:text-[#667085]"
            dangerouslySetInnerHTML={{ __html: sanitizedContent }}
          />
        ) : (
          <ArticleGeneratingState
            title={article.title}
            keyword={article.keyword?.keyword}
            status={article.status}
            pipeline={article.pipeline_status}
          />
        )}
      </div>

      <aside className="space-y-4">
        <ArticlePipelineStatus pipeline={article.pipeline_status} />

        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <h2 className="text-base font-semibold text-[#172B4D]">SEO QA</h2>
          {quality ? (
            <div className="mt-4 space-y-3">
              {(
                [
                  ['SEO', quality.seo_score ?? 0, 40],
                  ['Readability', quality.readability_score ?? 0, 30],
                  ['Media', quality.media_score ?? 0, 15],
                  ['WordPress', quality.wordpress_readiness_score ?? 0, 15],
                ] as const
              ).map(([label, value, max]) => {
                const numericValue = Number(value) || 0;
                const pct = Math.min(100, Math.max(0, Math.round((numericValue / max) * 100)));
                return (
                  <div key={label}>
                    <div className="mb-1 flex justify-between text-xs font-medium text-[#667085]">
                      <span>{label}</span>
                      <span className="font-semibold text-[#172B4D]">
                        {numericValue}/{max}
                      </span>
                    </div>
                    <div className="h-2 rounded-full bg-[#F1F5F9]">
                      <div className="h-2 rounded-full bg-[#2583E9]" style={{ width: `${pct}%` }} />
                    </div>
                  </div>
                );
              })}
              <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-4 text-center">
                <div className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">Total score</div>
                <div className="mt-1 text-3xl font-bold text-[#172B4D]">{quality.total_score ?? article.seo_score ?? 0}</div>
              </div>
            </div>
          ) : (
            <p className="mt-3 text-sm text-[#667085]">Chưa có quality report.</p>
          )}
        </div>

        {quality?.warnings && quality.warnings.length > 0 && (
          <div className="rounded-[14px] border border-[#E9A23B]/30 bg-[#FEF6E7] p-5">
            <h3 className="text-sm font-semibold text-[#172B4D]">Warnings</h3>
            <div className="mt-3 space-y-2 text-xs font-medium text-[#667085]">
              {quality.warnings.slice(0, 6).map((warning, index) => (
                <div key={index}>{warning}</div>
              ))}
            </div>
          </div>
        )}
      </aside>
    </div>
  );
}
