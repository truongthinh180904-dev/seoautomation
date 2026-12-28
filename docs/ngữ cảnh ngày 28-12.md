# BÁO CÁO NGỮ CẢNH & TIẾN ĐỘ (NGÀY 28/12/2026)

> Tiếp nối [ngữ cảnh ngày 25-12](./ngữ%20cảnh%20ngày%2025-12.md) và [kế hoạch tinh giản & tự động hóa SEO 28-12](./ke-hoach-tinh-gian-va-tu-dong-hoa-seo-28-12.md). Phiên này tập trung rà soát chất lượng thực tế Phase 0–4, nâng cấp toàn diện **Trợ lý AI Aura (`/chatbot`)** thành trợ lý điều phối đa năng (hiểu ý người dùng, tách model hợp lý, lập & duyệt lịch hàng loạt ngay trong chat) và tinh giản giao diện `/chatbot`.

---

## 1. Đánh giá thực tế Phase 0–4 & Bài viết sinh ra
- **Xác nhận triển khai Phase 0–4:** Đầy đủ các service/command/model mới (`ClaudeSeoDataAnalystService`, `AuraActionEngineService`, `AutoIndexingService`, `ExternalLinkAuditService`, `ProcessAutopilotPublishingCommand`, `SendWeeklySeoDigestCommand`, `ClosedLoopAutopilotTest`, 3 migrations, UI mới).
- **Test viết bài thật bằng Claude Sonnet 4.6 (`nhakhoasmile.vn`):**
  - `"nha khoa sài gòn giá rẻ"`: **1.893 từ**, 8 H2, 7 H3, 1 bảng, 3 FAQ, điểm SEO **92/100** (~85s), 0 cụm từ sáo rỗng kiểu AI, 0 giá bịa.
  - `"niềng răng trong suốt giá bao nhiêu"`: **2.291 từ**, 8 H2, 11 H3, 2 bảng, 3 FAQ, điểm SEO **92/100** (~97s), 0 cụm từ sáo rỗng kiểu AI, 0 giá bịa.
  - Đánh giá chất lượng bài viết: ~**8.5/10** (văn phong tự nhiên, cấu trúc chuẩn, chống bịa tốt; nếu nạp bảng giá thật vào Brand Knowledge sẽ tiệm cận 9.5–10/10).
- **Điểm cần lưu ý ở hệ thống phân tích tự động (tồn đọng nhẹ để tinh chỉnh sau):**
  - `QAValidationJob`: sau khi chạy Self-Healing Auto-Fix 1 lượt chưa chấm lại điểm QA mới; ngưỡng sàn `max(50, min_qa_score)` nên nâng sàn tối thiểu lên 85.
  - `ClaudeSeoDataAnalystService`: fallback khi thiếu số liệu còn dùng vài ngưỡng/chuỗi impact cố định; vị trí trung bình nên cân nhắc trọng số theo impressions.

---

## 2. Nâng cấp Trợ lý AI Aura (`/chatbot`) — Bộ não, Model & Lên lịch hàng loạt

### 2.1 Kiến trúc phân tách Model
- **Trò chuyện, hiểu ý & tư vấn ngữ cảnh (`AgentType::ASSISTANT_CHAT`):** Định tuyến sang **`openai / gpt-4.1-mini`** (fallback `gemini-2.5-flash` → `claude-sonnet-4-6`) — phản hồi nhanh (~2–5s), ngắn gọn, thân thiện.
- **Viết bài SEO (`ConversationController::callClaudeWriter` + Writing pipeline):** Tự động gọi **Claude Sonnet 4.6** kèm `GoogleSeoPolicyService` (fallback Gemini).
- **Phân tích sâu GSC/GA4 (`ClaudeSeoDataAnalystService`):** Đã chuyển đúng sang **Claude Sonnet 4.6** (`AgentType::WRITING`).

### 2.2 Các file Backend đã tạo / cập nhật
| File | Nội dung |
|---|---|
| `backend/app/Enums/AgentType.php` | Bổ sung `case ASSISTANT_CHAT = 'assistant_chat'` (`Trợ lý AI Aura`). |
| `backend/app/Services/AI/WorkspaceAIConfigService.php` | Định tuyến `ASSISTANT_CHAT` → `openai (gpt-4.1-mini)` → `gemini` → `anthropic`. |
| `backend/app/Services/Chatbot/AuraAgentBrain.php` | Bộ não điều phối LLM của Aura: chuẩn hóa từ khóa bỏ tiểu từ dư (`nha`, `nhé`, `đi`, `giúp mình`...), nhận diện lời chào (`isGreeting`), điều phối 9 hành động: `write_article`, `propose_bulk_plan`, `revise_bulk_plan`, `confirm_bulk_plan`, `analyze_performance`, `aura_proposals`, `clarify`, `smalltalk`, `chat`. Cửa sổ ngữ cảnh lịch sử tăng lên 6.000 ký tự. |
| `backend/app/Services/Chatbot/AuraBulkPlanService.php` | **Mới:** Luồng lập kế hoạch hàng loạt tương tác ngay trong chat: (1) Đọc 30 bài viết hiện có + GSC/GA4 + Brand Knowledge để đề xuất chuỗi từ khóa mới không trùng; (2) Cho phép sửa tự nhiên (bỏ/thêm từ khóa, đổi số bài/ngày, đổi giờ đăng); (3) Khi người dùng duyệt → tự cập nhật `WebsiteAutomationRule` và tạo `BulkBatch` + dispatch `ProcessBulkBatchJob` (có kiểm tra & giữ chỗ credit). |
| `backend/app/Services/Chatbot/SmartCopilotService.php` | Fix lỗi `AgentType::RESEARCH` không tồn tại & tham số thừa `taskType` (nguyên nhân khiến trước đây luôn rơi về template cố định); sửa `articles_per_day_limit`; nạp đầy đủ dữ liệu thật Workspace (bài viết gần đây, Brand Profiles, đề xuất Aura đang chờ, cấu hình Autopilot, GSC/GA4). |
| `backend/app/Http/Controllers/Api/V1/Chatbot/ConversationController.php` | Tích hợp `AuraAgentBrain` + `AuraBulkPlanService` + `callClaudeWriter` (Claude Sonnet); **fix bug mất trí nhớ khi hội thoại > 10 tin nhắn** bằng `->reorder()->orderByDesc('id')->limit(50)` (nhớ tối đa **50 tin nhắn mới nhất**); chặn cờ `$isConfirmation` viết bài lẻ khớp nhầm từ `"ok"`/`"oke"`/`"duyệt"`. |
| `backend/app/Services/SEO/Intelligence/ClaudeSeoDataAnalystService.php` | Đổi `AgentType` sang `WRITING` để chạy đúng Claude Sonnet thay vì rơi sang Gemini utility. |
| `backend/tests/Unit/AuraAgentBrainKeywordTest.php` | **Mới:** Unit test chuẩn hóa từ khóa (`nha khoa sài gòn giá rẻ nha` → `nha khoa sài gòn giá rẻ`) & nhận diện lời chào. |
| `backend/tests/Feature/AuraBulkPlanChatTest.php` | **Mới:** Feature test end-to-end 3 bước (đề xuất → sửa → duyệt tạo `BulkBatch` + cập nhật lịch) có sẵn 14 tin nhắn lịch sử cũ. |

### 2.3 Tinh giản Giao diện `/chatbot` (Frontend)
| File | Nội dung |
|---|---|
| `frontend/app/(dashboard)/chatbot/page.tsx` | Bỏ thanh Skill Quick Selector bị lặp ở dưới ô chat (giữ chọn Skill ở header); rút gọn cụm thông tin lặp trên header; bổ sung lọc tiểu từ đuôi câu ở `extractKeywordFromPrompt`. |
| `frontend/components/features/chatbot/QuickPromptPills.tsx` | Tối giản từ 8 nút gợi ý xuống còn **4 nút cốt lõi**: *Viết bài SEO*, *Phân tích GSC / GA4*, *Tối ưu bài & Link*, *Nghiên cứu từ khóa*. |
| `frontend/components/features/chatbot/ChatInputBox.tsx` | Cập nhật nhãn chọn chế độ AI khớp thực tế (*Tự động · Sonnet viết bài & AI nhanh tư vấn* / *Chuyên sâu Pillar · Claude Sonnet 4.6*). |
| `frontend/components/features/chatbot/ChatMessageItem.tsx` | **Chỉ đóng khung hộp trắng khi là bài viết SEO (`article_preview`)**; tin nhắn trò chuyện/tư vấn/phân tích thông thường hiển thị thoáng không viền khung. |

---

## 3. Kết quả kiểm chứng
- **Backend tests:**
  - Full suite (sau nâng cấp Aura Brain & Sonnet writer): **434/434 PASS** (3.640 assertions).
  - Test riêng Chatbot / Aura / Bulk Plan (`AuraBulkPlanChatTest` + `AuraAgentBrainKeywordTest`): **8/8 PASS** (31 assertions).
- **Frontend TypeScript (`npx tsc --noEmit`):** **PASS (0 lỗi)**.
- **Frontend `/chatbot` (`http://localhost:3000/chatbot`):** **HTTP 200 OK**.
- **Kiểm thử thực tế 9/9 kịch bản trên `/chatbot` (100% HTTP 200, đã dọn sạch dữ liệu test):**
  1. `"xin chào"` → `greeting` (0.0s, chào tự nhiên, không khung).
  2. `"web mình đang có bao nhiêu bài rồi, nên ưu tiên làm gì?"` → `performance_analysis` (đọc dữ liệu thật).
  3. `"tuần này traffic GSC và GA4 thế nào?"` → `performance_analysis` (2.211 clicks, 38.583 hiển thị, CTR 5.73%, 89 chuyển đổi).
  4. `"gợi ý chủ đề viết thêm dựa trên GSC/GA4, lên lịch mỗi ngày 2 bài"` → `bulk_plan_draft`.
  5. `"bỏ số 2, đổi thành 1 bài/ngày lúc 08:30"` → `bulk_plan_draft` (cập nhật đúng bản nháp mới nhất).
  6. `"oke bạn lên lịch đi á"` → `bulk_plan_confirmed` (2.5s — tạo thật `BulkBatch` 7 từ khóa + lưu lịch `1 bài/ngày · 08:30`).
  7. `"chuyển sang ảnh stock 0đ"` → `system_config_updated` (2.3s).
  8. `"viết bài đi"` → `clarification` (2.7s — hỏi lại chủ đề, không tự bịa).
  9. `"xem các đề xuất tối ưu của aura"` → `aura_proposals` (2.2s — liệt kê đúng đề xuất đang chờ).

---

## 4. Việc có thể làm tiếp ở phiên sau
1. Cho phép bấm/nhắn **áp dụng trực tiếp đề xuất Aura (#1, #2 — làm mới bài, đẩy Internal Link)** ngay trong `/chatbot` (hiện đang xem trong chat và bấm áp dụng tại Dashboard).
2. Nâng chất lượng vòng lặp QA: chấm lại điểm QA sau lượt Self-Healing Auto-Fix và nâng sàn `min_qa_score_for_auto_publish` tối thiểu lên 85.
3. Commit sạch toàn bộ thay đổi Phase 0–4 + nâng cấp Aura Chatbot sau khi bạn nghiệm thu trên trình duyệt.
