"use client";

import KeywordImportPage from '../../keywords/import/page';

const steps = [
  'Upload Excel',
  'Map columns',
  'Validate rows',
  'Campaign planning',
  'Cost estimate',
  'Confirm import',
  'Start processing',
];

export default function ImportWizardPage() {
  return (
    <div className="space-y-6">
      <div className="bg-white p-6 rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <h1 className="text-xl md:text-2xl font-semibold tracking-tight text-[#172B4D]">
          Nhập Từ Khóa &amp; Kế Hoạch Chiến Dịch
        </h1>
        <p className="mt-1 text-xs text-[#667085]">
          Luồng 7 bước chuẩn hóa dữ liệu từ tệp Excel / CSV sang chiến dịch sản xuất nội dung.
        </p>
      </div>

      <div className="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-7 gap-2.5">
        {steps.map((step, index) => (
          <div
            key={step}
            className="rounded-[14px] border border-[#E8EDF3] bg-white p-3.5 text-center shadow-[0_1px_2px_rgba(16,24,40,0.03)]"
          >
            <div className="mx-auto flex h-7 w-7 items-center justify-center rounded-full bg-[#EAF3FF] text-xs font-semibold text-[#2583E9]">
              {index + 1}
            </div>
            <div className="mt-2 text-xs font-medium text-[#172B4D]">{step}</div>
          </div>
        ))}
      </div>

      <KeywordImportPage />
    </div>
  );
}
