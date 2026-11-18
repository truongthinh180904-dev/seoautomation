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
      <div className="bg-white p-5 rounded-3xl border border-slate-100 shadow-xs">
        <h1 className="text-xl md:text-2xl font-semibold tracking-tight text-slate-800">Nhập Từ Khóa &amp; Kế Hoạch Chiến Dịch</h1>
        <p className="mt-1 text-xs text-slate-500">Luồng 7 bước chuẩn hóa dữ liệu từ tệp Excel / CSV sang chiến dịch sản xuất nội dung.</p>
      </div>

      <div className="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-7 gap-2">
        {steps.map((step, index) => (
          <div key={step} className="rounded-2xl border border-slate-100 bg-white p-3 text-center shadow-2xs">
            <div className="mx-auto flex h-7 w-7 items-center justify-center rounded-xl bg-blue-50 text-xs font-semibold text-blue-700">
              {index + 1}
            </div>
            <div className="mt-2 text-xs font-medium text-slate-700">{step}</div>
          </div>
        ))}
      </div>

      <KeywordImportPage />
    </div>
  );
}
