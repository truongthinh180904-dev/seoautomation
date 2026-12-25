"use client";

import React, { useCallback, useState } from 'react';
import { useDropzone } from 'react-dropzone';
import { UploadCloud, AlertCircle } from 'lucide-react';
import * as XLSX from 'xlsx';

interface KeywordImportDropzoneProps {
  onFileParsed: (file: File, data: KeywordImportPreviewRow[]) => void;
}

export default function KeywordImportDropzone({ onFileParsed }: KeywordImportDropzoneProps) {
  const [error, setError] = useState('');

  const onDrop = useCallback((acceptedFiles: File[]) => {
    setError('');
    const file = acceptedFiles[0];
    
    if (!file) return;

    const reader = new FileReader();
    reader.onload = (e) => {
      try {
        const data = new Uint8Array(e.target?.result as ArrayBuffer);
        const workbook = XLSX.read(data, { type: 'array' });
        const firstSheetName = workbook.SheetNames[0];
        const worksheet = workbook.Sheets[firstSheetName];
        
        const rawJson = XLSX.utils.sheet_to_json(worksheet, { header: 1 }) as unknown[][];
        
        if (rawJson.length < 2) {
          setError('File Excel rỗng hoặc không đúng định dạng (cần Header ở dòng 1).');
          return;
        }

        const mappedData = rawJson
          .slice(1)
          .map((row) => ({
            keyword: String(row[0] ?? '').trim(),
          }))
          .filter((item) => item.keyword);

        onFileParsed(file, mappedData);
      } catch {
        setError('Lỗi khi đọc file Excel. Đảm bảo file không bị lỗi định dạng.');
      }
    };
    reader.readAsArrayBuffer(file);
  }, [onFileParsed]);

  const { getRootProps, getInputProps, isDragActive } = useDropzone({ 
    onDrop,
    accept: {
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': ['.xlsx'],
      'application/vnd.ms-excel': ['.xls'],
      'text/csv': ['.csv']
    },
    maxFiles: 1
  });

  return (
    <div className="w-full">
      <div 
        {...getRootProps()} 
        className={`border-2 border-dashed rounded-[14px] p-10 text-center cursor-pointer transition-colors duration-200
          ${isDragActive ? 'border-[#2583E9] bg-[#EAF3FF]/60' : 'border-[#D5E0EC] hover:border-[#2583E9] bg-[#F8FAFC] hover:bg-[#EAF3FF]/30'}`}
      >
        <input {...getInputProps()} />
        <div className="flex flex-col items-center justify-center space-y-4">
          <div className={`p-4 rounded-[12px] border transition-colors ${isDragActive ? 'bg-[#EAF3FF] border-[#2583E9]/30 text-[#2583E9]' : 'bg-white border-[#E8EDF3] text-[#667085]'}`}>
            <UploadCloud className={`w-10 h-10 ${isDragActive ? 'text-[#2583E9]' : 'text-[#667085]'}`} />
          </div>
          <div>
            <p className="text-base font-semibold text-[#172B4D]">
              {isDragActive ? 'Thả file Excel vào đây...' : 'Kéo thả file Excel hoặc click để chọn'}
            </p>
            <p className="text-[#667085] mt-1 text-sm">Hệ thống hỗ trợ .xlsx, .xls, .csv</p>
          </div>
        </div>
      </div>
      {error && (
        <div className="mt-4 flex items-center gap-3 text-[#E35D5B] bg-[#FEF2F2] border border-[#FECACA]/60 p-3.5 rounded-[10px] text-sm font-medium animate-in fade-in">
          <AlertCircle className="w-4 h-4 flex-shrink-0" />
          {error}
        </div>
      )}
    </div>
  );
}
