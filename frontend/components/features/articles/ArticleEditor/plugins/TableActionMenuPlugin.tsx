'use client';

import React, { useCallback, useEffect, useState } from 'react';
import { useLexicalComposerContext } from '@lexical/react/LexicalComposerContext';
import {
  $getSelection,
  $isRangeSelection,
  SELECTION_CHANGE_COMMAND,
  COMMAND_PRIORITY_LOW,
} from 'lexical';
import {
  $deleteTableColumn__EXPERIMENTAL,
  $deleteTableRow__EXPERIMENTAL,
  $getTableCellNodeFromLexicalNode,
  $getTableNodeFromLexicalNodeOrThrow,
  $insertTableColumn__EXPERIMENTAL,
  $insertTableRow__EXPERIMENTAL,
  $isTableCellNode,
  $isTableRowNode,
  TableCellHeaderStates,
} from '@lexical/table';
import {
  Columns,
  Heading,
  Plus,
  Rows,
  Table,
  Trash2,
} from 'lucide-react';
import { cn } from '@/lib/utils';

export default function TableActionMenuPlugin() {
  const [editor] = useLexicalComposerContext();
  const [isInsideTable, setIsInsideTable] = useState(false);
  const [hasHeaderRow, setHasHeaderRow] = useState(false);

  const checkTableState = useCallback(() => {
    editor.getEditorState().read(() => {
      const selection = $getSelection();
      if (!$isRangeSelection(selection)) {
        setIsInsideTable(false);
        return;
      }

      const node = selection.anchor.getNode();
      const cellNode = $getTableCellNodeFromLexicalNode(node);
      if (!cellNode) {
        setIsInsideTable(false);
        return;
      }

      setIsInsideTable(true);
      try {
        const tableNode = $getTableNodeFromLexicalNodeOrThrow(cellNode);
        const firstRow = tableNode.getFirstChild();
        if ($isTableRowNode(firstRow)) {
          const cells = firstRow.getChildren();
          const isHeader = cells.some(
            (c) => $isTableCellNode(c) && c.hasHeaderState(TableCellHeaderStates.ROW)
          );
          setHasHeaderRow(isHeader);
        }
      } catch {
        // Table not found or deleted
      }
    });
  }, [editor]);

  useEffect(() => {
    return editor.registerCommand(
      SELECTION_CHANGE_COMMAND,
      () => {
        checkTableState();
        return false;
      },
      COMMAND_PRIORITY_LOW
    );
  }, [editor, checkTableState]);

  useEffect(() => {
    return editor.registerUpdateListener(({ editorState }) => {
      editorState.read(checkTableState);
    });
  }, [editor, checkTableState]);

  const insertRow = (after: boolean) => {
    editor.update(() => {
      $insertTableRow__EXPERIMENTAL(after);
    });
  };

  const insertCol = (after: boolean) => {
    editor.update(() => {
      $insertTableColumn__EXPERIMENTAL(after);
    });
  };

  const deleteRow = () => {
    editor.update(() => {
      $deleteTableRow__EXPERIMENTAL();
    });
  };

  const deleteCol = () => {
    editor.update(() => {
      $deleteTableColumn__EXPERIMENTAL();
    });
  };

  const toggleHeader = () => {
    editor.update(() => {
      const selection = $getSelection();
      if (!$isRangeSelection(selection)) return;
      const node = selection.anchor.getNode();
      const cellNode = $getTableCellNodeFromLexicalNode(node);
      if (!cellNode) return;

      const tableNode = $getTableNodeFromLexicalNodeOrThrow(cellNode);
      const firstRow = tableNode.getFirstChild();
      if ($isTableRowNode(firstRow)) {
        const cells = firstRow.getChildren();
        const nextState = hasHeaderRow
          ? TableCellHeaderStates.NO_STATUS
          : TableCellHeaderStates.ROW;
        cells.forEach((c) => {
          if ($isTableCellNode(c)) {
            c.setHeaderStyles(nextState);
          }
        });
        setHasHeaderRow(!hasHeaderRow);
      }
    });
  };

  const deleteTable = () => {
    editor.update(() => {
      const selection = $getSelection();
      if (!$isRangeSelection(selection)) return;
      const node = selection.anchor.getNode();
      const cellNode = $getTableCellNodeFromLexicalNode(node);
      if (!cellNode) return;
      const tableNode = $getTableNodeFromLexicalNodeOrThrow(cellNode);
      tableNode.remove();
      setIsInsideTable(false);
    });
  };

  if (!isInsideTable) return null;

  return (
    <div className="sticky top-12 z-20 mx-4 my-2 flex flex-wrap items-center gap-1 rounded-xl border border-sky-200 bg-sky-50/95 p-1.5 shadow-sm backdrop-blur transition-all">
      <div className="flex items-center gap-1.5 px-2 text-xs font-semibold text-sky-800">
        <Table className="h-3.5 w-3.5 text-sky-600" />
        <span>Thao tác bảng:</span>
      </div>

      <div className="h-4 w-px bg-sky-200" />

      {/* Rows */}
      <button
        type="button"
        onClick={() => insertRow(false)}
        className="inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs font-medium text-slate-700 hover:bg-sky-100 hover:text-sky-900 transition-colors"
        title="Thêm hàng lên trên"
      >
        <Plus className="h-3 w-3 text-sky-600" /> Hàng trên
      </button>

      <button
        type="button"
        onClick={() => insertRow(true)}
        className="inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs font-medium text-slate-700 hover:bg-sky-100 hover:text-sky-900 transition-colors"
        title="Thêm hàng xuống dưới"
      >
        <Plus className="h-3 w-3 text-sky-600" /> Hàng dưới
      </button>

      <div className="h-4 w-px bg-sky-200" />

      {/* Columns */}
      <button
        type="button"
        onClick={() => insertCol(false)}
        className="inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs font-medium text-slate-700 hover:bg-sky-100 hover:text-sky-900 transition-colors"
        title="Thêm cột bên trái"
      >
        <Plus className="h-3 w-3 text-sky-600" /> Cột trái
      </button>

      <button
        type="button"
        onClick={() => insertCol(true)}
        className="inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs font-medium text-slate-700 hover:bg-sky-100 hover:text-sky-900 transition-colors"
        title="Thêm cột bên phải"
      >
        <Plus className="h-3 w-3 text-sky-600" /> Cột phải
      </button>

      <div className="h-4 w-px bg-sky-200" />

      {/* Header Toggle */}
      <button
        type="button"
        onClick={toggleHeader}
        className={cn(
          "inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs font-medium transition-colors",
          hasHeaderRow
            ? "bg-sky-200 text-sky-800 font-semibold"
            : "text-slate-700 hover:bg-sky-100 hover:text-sky-900"
        )}
        title="Bật/Tắt hàng tiêu đề bảng"
      >
        <Heading className="h-3 w-3 text-sky-600" /> Tiêu đề hàng
      </button>

      <div className="h-4 w-px bg-sky-200" />

      {/* Delete Row & Col */}
      <button
        type="button"
        onClick={deleteRow}
        className="inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs font-medium text-rose-600 hover:bg-rose-100 transition-colors"
        title="Xóa hàng hiện tại"
      >
        <Rows className="h-3 w-3" /> Xóa hàng
      </button>

      <button
        type="button"
        onClick={deleteCol}
        className="inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs font-medium text-rose-600 hover:bg-rose-100 transition-colors"
        title="Xóa cột hiện tại"
      >
        <Columns className="h-3 w-3" /> Xóa cột
      </button>

      <div className="h-4 w-px bg-sky-200" />

      {/* Delete Table */}
      <button
        type="button"
        onClick={deleteTable}
        className="inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs font-medium text-rose-700 hover:bg-rose-100 transition-colors"
        title="Xóa toàn bộ bảng"
      >
        <Trash2 className="h-3 w-3" /> Xóa bảng
      </button>
    </div>
  );
}
