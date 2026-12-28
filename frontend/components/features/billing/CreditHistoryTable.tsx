"use client";

import React from 'react';
import { Loader2, PlusCircle, MinusCircle, RefreshCcw, ShieldCheck } from 'lucide-react';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';

interface CreditHistoryTableProps {
  transactions: CreditTransactionItem[];
  isLoading?: boolean;
}

export function CreditHistoryTable({
  transactions = [],
  isLoading = false,
}: CreditHistoryTableProps) {
  if (isLoading) {
    return (
      <div className="rounded-[12px] border border-[#E8EDF3] bg-white p-8 text-center">
        <Loader2 className="mx-auto h-6 w-6 animate-spin text-[#2583E9]" />
        <p className="mt-2 text-xs text-[#667085]">Đang tải lịch sử giao dịch credit...</p>
      </div>
    );
  }

  if (transactions.length === 0) {
    return (
      <div className="rounded-[12px] border border-[#E8EDF3] bg-white p-8 text-center">
        <p className="text-sm text-[#667085]">Chưa có giao dịch biến động credit nào.</p>
      </div>
    );
  }

  const getTypeBadge = (type: string, label: string) => {
    switch (type) {
      case 'subscription_grant':
        return (
          <Badge variant="outline" className="border-[#16A36A]/30 bg-[#ECFDF5] text-[#16A36A] font-medium whitespace-nowrap">
            <RefreshCcw className="mr-1 h-3 w-3 inline" /> {label}
          </Badge>
        );
      case 'admin_adjust':
        return (
          <Badge variant="outline" className="border-[#2583E9]/30 bg-[#EAF3FF] text-[#2583E9] font-medium whitespace-nowrap">
            <ShieldCheck className="mr-1 h-3 w-3 inline" /> {label}
          </Badge>
        );
      case 'usage_deduction':
        return (
          <Badge variant="outline" className="border-[#E8EDF3] bg-[#F8FAFC] text-[#667085] font-medium whitespace-nowrap">
            <MinusCircle className="mr-1 h-3 w-3 inline" /> {label}
          </Badge>
        );
      case 'refund':
        return (
          <Badge variant="outline" className="border-[#3895E8]/30 bg-[#EAF3FF] text-[#3895E8] font-medium whitespace-nowrap">
            <PlusCircle className="mr-1 h-3 w-3 inline" /> {label}
          </Badge>
        );
      default:
        return (
          <Badge variant="outline" className="font-medium whitespace-nowrap">
            {label}
          </Badge>
        );
    }
  };

  return (
    <div className="overflow-x-auto rounded-[12px] border border-[#E8EDF3] bg-white">
      <Table>
        <TableHeader className="bg-[#F8FAFC]">
          <TableRow className="border-b border-[#E8EDF3]">
            <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Thời gian</TableHead>
            <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Loại giao dịch</TableHead>
            <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Biến động</TableHead>
            <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Số dư sau</TableHead>
            <TableHead className="text-xs font-semibold text-[#667085] min-w-[200px]">Diễn giải</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {transactions.map((tx) => {
            const isPositive = tx.amount > 0;

            return (
              <TableRow key={tx.id} className="hover:bg-[#F8FAFC] border-b border-[#E8EDF3]">
                <TableCell className="text-xs text-[#667085] whitespace-nowrap">
                  {new Date(tx.created_at).toLocaleString('vi-VN')}
                </TableCell>
                <TableCell className="whitespace-nowrap">
                  {getTypeBadge(tx.type, tx.type_label)}
                </TableCell>
                <TableCell className="whitespace-nowrap">
                  <span
                    className={`inline-flex items-center font-mono text-xs font-semibold ${
                      isPositive ? 'text-[#16A36A]' : 'text-[#E35D5B]'
                    }`}
                  >
                    {isPositive ? `+${tx.amount.toLocaleString()}` : tx.amount.toLocaleString()} credit
                  </span>
                </TableCell>
                <TableCell className="font-mono text-xs font-semibold text-[#172B4D] whitespace-nowrap">
                  {tx.balance_after.toLocaleString()} credit
                </TableCell>
                <TableCell className="text-xs text-[#667085]">
                  {tx.description || '—'}
                </TableCell>
              </TableRow>
            );
          })}
        </TableBody>
      </Table>
    </div>
  );
}
