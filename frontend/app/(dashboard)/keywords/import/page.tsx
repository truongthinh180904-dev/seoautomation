"use client";

import { useState } from 'react';
import KeywordImportDropzone from '@/components/features/keywords/KeywordImportDropzone';
import { useKeywordImport, useKeywordImportPreview } from '@/hooks/useKeywords';
import { PageHeader } from '@/components/shared/PageHeader';
import { Button } from '@/components/ui/button';
import { AlertCircle, ArrowLeft, CheckCircle2 } from 'lucide-react';
import Link from 'next/link';

export default function KeywordImportPage() {
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [parsedData, setParsedData] = useState<KeywordImportPreviewRow[]>([]);
  const [serverPreview, setServerPreview] = useState<KeywordImportPreviewResult | null>(null);
  const [importResult, setImportResult] = useState<KeywordImportResult | null>(null);
  const [importError, setImportError] = useState('');
  
  const importMutation = useKeywordImport();
  const previewMutation = useKeywordImportPreview();

  const handleConfirm = () => {
    if (!selectedFile) return;

    importMutation.mutate({ file: selectedFile }, {
      onSuccess: (data) => {
        setImportError('');
        setImportResult(data);
      },
      onError: (error) => {
        setImportError(error instanceof Error ? error.message : 'Import thất bại. Vui lòng thử lại.');
      }
    });
  };

  const handleFileParsed = (file: File, rows: KeywordImportPreviewRow[]) => {
    setSelectedFile(file);
    setParsedData(rows);
    setServerPreview(null);
    previewMutation.mutate({ file }, {
      onSuccess: (data) => {
        setServerPreview(data);
        setImportError('');
      },
      onError: (error) => {
        setImportError(error instanceof Error ? error.message : 'Không preview được file import.');
      },
    });
  };

  if (importResult) {
    return (
      <div className="max-w-2xl mx-auto mt-10 animate-in zoom-in-95 duration-300">
        <div className="bg-white rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] border border-[#E8EDF3] p-8 text-center space-y-6">
          <div className="w-16 h-16 bg-[#ECFDF5] text-[#16A36A] rounded-full flex items-center justify-center mx-auto border border-[#A7F3D0]">
            <CheckCircle2 className="w-8 h-8" />
          </div>
          <div>
            <h2 className="text-2xl font-semibold text-[#172B4D] tracking-tight">Import Thành Công!</h2>
            <p className="text-[#667085] mt-2 text-sm">Hệ thống đang đẩy dữ liệu vào Background Job để AI xử lý.</p>
          </div>
          
          <div className="bg-[#F8FAFC] rounded-[12px] p-6 text-left grid grid-cols-3 gap-4 border border-[#E8EDF3]">
            <div className="text-center">
              <div className="text-3xl font-semibold text-[#16A36A]">{importResult.imported}</div>
              <div className="text-xs font-medium text-[#667085] mt-1.5 uppercase tracking-wide">Đã thêm mới</div>
            </div>
            <div className="text-center border-l border-r border-[#E8EDF3]">
              <div className="text-3xl font-semibold text-[#E9A23B]">{importResult.skipped}</div>
              <div className="text-xs font-medium text-[#667085] mt-1.5 uppercase tracking-wide">Bỏ qua (Trùng)</div>
            </div>
            <div className="text-center">
              <div className="text-3xl font-semibold text-[#E35D5B]">{importResult.errors.length}</div>
              <div className="text-xs font-medium text-[#667085] mt-1.5 uppercase tracking-wide">Lỗi</div>
            </div>
          </div>

          <Link href="/keywords" className="inline-block">
            <Button size="lg">
              Quay lại quản lý từ khoá
            </Button>
          </Link>
        </div>
      </div>
    );
  }

  return (
    <div className="max-w-5xl mx-auto space-y-6">
      <PageHeader
        title="Import Từ Khoá (Excel)"
        description="Đẩy hàng loạt từ khoá vào Pipeline tự động SEO"
        actions={
          <Link href="/keywords">
            <Button variant="outline">
              <ArrowLeft className="w-4 h-4 mr-1.5" />
              Quay lại danh sách
            </Button>
          </Link>
        }
      />

      {!parsedData.length ? (
        <div className="bg-white p-6 sm:p-8 rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] border border-[#E8EDF3]">
          <KeywordImportDropzone onFileParsed={handleFileParsed} />
          
          <div className="mt-6 bg-[#EAF3FF]/60 border border-[#2583E9]/20 rounded-[12px] p-5">
            <h3 className="font-semibold text-[#172B4D] mb-2.5 flex items-center gap-2 text-sm">
              <span className="bg-[#2583E9] text-white w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-semibold">i</span>
              Hướng dẫn định dạng file
            </h3>
            <ul className="list-disc pl-6 text-xs sm:text-sm text-[#667085] space-y-1.5">
              <li>Dòng 1 luôn luôn là <strong className="text-[#172B4D]">Header</strong> (Tên cột).</li>
              <li>Cột A (Đầu tiên) phải chứa dữ liệu <strong className="text-[#172B4D]">Từ khoá (Keyword)</strong>.</li>
              <li>Hỗ trợ thêm các cột v2: campaign_id, search_intent, target_word_count, internal_links, featured_image_url, image_urls.</li>
            </ul>
          </div>
        </div>
      ) : (
        <div className="bg-white rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] border border-[#E8EDF3] overflow-hidden">
          <div className="p-6 border-b border-[#E8EDF3] flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-[#F8FAFC]">
            <div>
              <h2 className="text-lg font-semibold text-[#172B4D]">Xác nhận dữ liệu Preview</h2>
              <p className="text-[#667085] mt-1 text-sm">
                {previewMutation.isPending
                  ? 'Đang kiểm tra file bằng backend...'
                  : <>Tìm thấy <strong className="text-[#2583E9]">{serverPreview?.valid_rows ?? parsedData.length}</strong> dòng hợp lệ.</>}
              </p>
            </div>
            <div className="flex gap-2.5 w-full sm:w-auto">
              <Button
                variant="outline"
                onClick={() => {
                  setSelectedFile(null);
                  setParsedData([]);
                }}
                className="flex-1 sm:flex-none"
                disabled={importMutation.isPending}
              >
                Hủy & Tải file khác
              </Button>
              <Button
                onClick={handleConfirm}
                className="flex-1 sm:flex-none"
                disabled={importMutation.isPending || previewMutation.isPending || serverPreview?.quota_check.can_proceed === false}
              >
                {importMutation.isPending ? 'Đang Import...' : 'Xác nhận đẩy vào DB'}
              </Button>
            </div>
          </div>

          {importError && (
            <div className="mx-6 mt-5 flex items-center gap-3 rounded-[10px] border border-[#FECACA]/60 bg-[#FEF2F2] p-3.5 text-sm font-medium text-[#E35D5B]">
              <AlertCircle className="h-4 w-4 flex-shrink-0" />
              {importError}
            </div>
          )}

          {serverPreview && (
            <div className="mx-6 mt-5 grid grid-cols-1 gap-4 lg:grid-cols-3">
              <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-4">
                <div className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">Validation</div>
                <div className="mt-1.5 text-2xl font-semibold text-[#172B4D]">{serverPreview.valid_rows}/{serverPreview.total_rows}</div>
                <div className="mt-1 text-xs text-[#667085]">{serverPreview.invalid_rows} dòng lỗi</div>
              </div>
              <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-4">
                <div className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">Estimated cost</div>
                <div className="mt-1.5 text-2xl font-semibold text-[#172B4D]">${serverPreview.estimated_cost.total_estimated_usd.toFixed(4)}</div>
                <div className="mt-1 text-xs text-[#667085]">{serverPreview.estimated_cost.serper_calls} Serper calls</div>
              </div>
              <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-4">
                <div className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">Quota</div>
                <div className="mt-1.5 text-2xl font-semibold text-[#172B4D]">
                  {serverPreview.quota_check.articles_remaining ?? '∞'}
                </div>
                <div className="mt-1 text-xs text-[#667085]">bài còn lại tháng này</div>
              </div>
            </div>
          )}

          {serverPreview && (serverPreview.errors.length > 0 || serverPreview.warnings.length > 0) && (
            <div className="mx-6 mt-5 rounded-[12px] border border-[#FDE68A] bg-[#FEF6E7] p-4">
              <div className="font-semibold text-[#172B4D] text-sm">Import report</div>
              <div className="mt-2 space-y-1.5 text-xs font-medium text-[#B45309]">
                {[...serverPreview.errors, ...serverPreview.warnings].slice(0, 8).map((item, index) => (
                  <div key={index}>Row {item.row}: {item.message}</div>
                ))}
              </div>
            </div>
          )}
          
          <div className="w-full overflow-x-auto mt-5">
            <table className="min-w-full divide-y divide-[#E8EDF3]">
              <thead className="bg-[#F8FAFC]">
                <tr>
                  <th className="px-6 py-3.5 text-left text-xs font-semibold text-[#667085] uppercase tracking-wider w-24 whitespace-nowrap">STT</th>
                  <th className="px-6 py-3.5 text-left text-xs font-semibold text-[#667085] uppercase tracking-wider">Từ khoá nhận diện</th>
                </tr>
              </thead>
              <tbody className="bg-white divide-y divide-[#E8EDF3]">
                {(serverPreview?.sample_rows ?? parsedData).slice(0, 5).map((row, idx) => (
                  <tr key={idx} className="hover:bg-[#F8FAFC] transition-colors">
                    <td className="px-6 py-4 text-sm font-medium text-[#98A2B3] whitespace-nowrap">{idx + 1}</td>
                    <td className="px-6 py-4 text-sm font-semibold text-[#172B4D]">{row.keyword}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          
          {parsedData.length > 5 && (
            <div className="p-4 text-center text-xs font-medium text-[#667085] border-t border-[#E8EDF3] bg-[#F8FAFC]">
              ...và {parsedData.length - 5} từ khoá khác đang ẩn
            </div>
          )}
        </div>
      )}
    </div>
  );
}
