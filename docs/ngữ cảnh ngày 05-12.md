# BÁO CÁO NGỮ CẢNH & TIẾN ĐỘ HOÀN THÀNH (NGÀY 05/12/2026)

> **MỤC ĐÍCH TÀI LIỆU:**  
> Tổng hợp toàn bộ các nâng cấp, tính năng mới, sửa lỗi, kết quả kiểm thử thực tế và lưu ý vận hành thực hiện trong phiên làm việc ngày 05/12/2026 để phiên làm việc tiếp theo nắm trọn ngữ cảnh mà không cần quét lại toàn bộ codebase.

---

## 1. TỔNG QUAN CÁC HẠNG MỤC ĐÃ HOÀN THÀNH

### 1.1. Kiến trúc Hybrid Multi-Model AI (Gemini + ChatGPT) & Chống bịa 3 lớp
- **Phân vai AI theo tác vụ (Task-Based Model Routing):**
  - Cập nhật [config/ai.php](file:///d:/Code/seoautomation/backend/config/ai.php), [config/ai_costs.php](file:///d:/Code/seoautomation/backend/config/ai_costs.php), [.env](file:///d:/Code/seoautomation/backend/.env), [.env.example](file:///d:/Code/seoautomation/backend/.env.example).
  - Các bước nặng dữ liệu đầu vào (SERP Research, Competitor/Content Analysis, Outline, Quét web, Trích xuất Style, QA): tự động định tuyến qua **`gemini-2.5-flash`**.
  - Bước viết bài chính (`WritingAgent`): tự động định tuyến qua **OpenAI ChatGPT**:
    - **Gói Tiêu chuẩn (Standard — mặc định):** `gpt-4.1-mini` (~100–200 VNĐ/bài 1.200–1.500 từ).
    - **Gói Chuyên sâu (Premium / Pillar Page):** `gpt-4.1` (~700–1.000 VNĐ/bài 1.800–2.500 từ).
  - Tự động fallback an toàn sang Gemini nếu chưa cấu hình key OpenAI.
- **Lưu & mã hóa API Key cấp Workspace từ Frontend:**
  - Tạo [WorkspaceAIConfigService.php](file:///d:/Code/seoautomation/backend/app/Services/AI/WorkspaceAIConfigService.php) và [AIProviderSettingsController.php](file:///d:/Code/seoautomation/backend/app/Http/Controllers/Api/V1/Settings/AIProviderSettingsController.php) (`GET/PUT /api/v1/settings/ai-providers`).
  - Mã hóa AES-256 (`Crypt::encryptString`) trong `workspaces.settings['ai_providers']`, chỉ trả về key che (`sk-pro...abcd`) cho FE.
  - Sửa [AIServiceProvider.php](file:///d:/Code/seoautomation/backend/app/Providers/AIServiceProvider.php), [OpenAIProvider.php](file:///d:/Code/seoautomation/backend/app/Providers/AI/OpenAIProvider.php), [GeminiProvider.php](file:///d:/Code/seoautomation/backend/app/Providers/AI/GeminiProvider.php), [AIProviderService.php](file:///d:/Code/seoautomation/backend/app/Services/AI/AIProviderService.php) để hỗ trợ đọc key động theo Workspace mà không crash nếu `.env` thiếu key.
- **Grounded Fact Sheet (Chống bịa 3 lớp):**
  - Tạo [FactSheetExtractorService.php](file:///d:/Code/seoautomation/backend/app/Services/AI/FactSheetExtractorService.php) và tích hợp vào [GenerateArticleJob.php](file:///d:/Code/seoautomation/backend/app/Jobs/AI/GenerateArticleJob.php) + [WritingAgent.php](file:///d:/Code/seoautomation/backend/app/Agents/WritingAgent.php).
  - Bắt buộc AI chỉ viết dựa trên dữ liệu đã xác minh từ Top 3 SERP + Hồ sơ Doanh nghiệp, tuyệt đối không bịa bảng giá, số liệu, năm thành lập hay chứng chỉ.

---

### 1.2. Quick Business Onboarding & Quét Website Doanh nghiệp
- Tạo [WebsiteBrandScannerService.php](file:///d:/Code/seoautomation/backend/app/Services/Brand/WebsiteBrandScannerService.php) và endpoint `POST /api/v1/brand-knowledge/scan-website` trong [BrandKnowledgeController.php](file:///d:/Code/seoautomation/backend/app/Http/Controllers/Api/V1/BrandKnowledgeController.php).
- Quét Homepage + các trang Giới thiệu/Dịch vụ/Liên hệ + `sitemap.xml` (có `UrlSafetyValidator` chống SSRF), trích xuất USP, sản phẩm/dịch vụ, hotline/email, danh sách URL nội bộ để dệt Internal Link và lưu thành Hồ sơ Doanh nghiệp (Skill) với 1 click.
- Giao diện Frontend: [QuickOnboardingScannerModal.tsx](file:///d:/Code/seoautomation/frontend/components/features/brand/QuickOnboardingScannerModal.tsx) gắn vào nút **Quét Web Tạo Nhanh** tại `/brand-knowledge`.

---

### 1.3. Copy Văn Phong từ Link Bài Viết Mẫu (Style Cloning)
- Tạo [StyleProfileExtractorService.php](file:///d:/Code/seoautomation/backend/app/Services/Brand/StyleProfileExtractorService.php) và endpoint `POST /api/v1/brand-knowledge/extract-style`.
- Nguyên tắc tách biệt: **Chỉ học văn phong, xưng hô, nhịp đoạn văn, bố cục H2/H3, bảng/list/callout, CTA** → lưu **Style Blueprint JSON** vào [BrandKnowledgeBase.php](file:///d:/Code/seoautomation/backend/app/Models/BrandKnowledgeBase.php) để tái sử dụng ($0 phí phân tích lại). Nội dung & sự thật bài viết mới vẫn lấy 100% từ **Top 3 SERP + Brand Knowledge**.
- Giao diện Frontend: [StyleCloningModal.tsx](file:///d:/Code/seoautomation/frontend/components/features/brand/StyleCloningModal.tsx) gắn vào nút **Copy Văn Phong** tại `/brand-knowledge`.

---

### 1.4. Hệ thống Ảnh Minh Họa & Tối ưu Chi phí Ảnh (Mặc định Ảnh Stock 0đ)
- **Sửa lỗi 404 model ảnh cũ (`imagen-4.0-generate-001`):** Nâng cấp [GeminiImageGenerationService.php](file:///d:/Code/seoautomation/backend/app/Services/Media/GeminiImageGenerationService.php):
  - Bổ sung chuỗi fallback: Gemini `:predict` → **`gemini-2.5-flash-image`** (`:generateContent`, hỗ trợ `inlineData.data`) → OpenAI Images.
  - Tự động lưu ảnh ra `public/storage`, gắn `featured_image_url` và chèn `<figure><img ...><figcaption>...</figcaption></figure>` trực tiếp vào HTML bài viết.
- **Đặt mặc định chế độ `stock` (0 VNĐ/ảnh):**
  - Cập nhật [StockImageSearchService.php](file:///d:/Code/seoautomation/backend/app/Services/Media/StockImageSearchService.php): hỗ trợ **Pexels + Unsplash** (key từ Workspace hoặc `.env`) + fallback miễn phí **Wikimedia Commons** (không cần API key).
  - Thêm giao diện chọn 3 chế độ ảnh (**Ảnh Stock Mặc định 0đ** / **Kết hợp Hybrid** / **AI Tạo Ảnh 100%**) cùng ô nhập Pexels/Unsplash API Key tại [settings/ai-providers/page.tsx](file:///d:/Code/seoautomation/frontend/app/(dashboard)/settings/ai-providers/page.tsx) (gắn vào Sidebar mục **Cấu hình AI & API Keys**).

---

### 1.5. Sửa các lỗi phát sinh trong quá trình kiểm thử
1. **Lỗi lệch/tách dòng khi chuyển tab Trực quan ⇄ HTML trong Article Editor:**
   - Sửa [htmlFormatter.ts](file:///d:/Code/seoautomation/frontend/components/features/articles/ArticleEditor/htmlFormatter.ts): chỉ xuống dòng ở thẻ Block, giữ nguyên các thẻ Inline (`strong`, `em`, `a`, `span`...) trên cùng 1 dòng; bổ sung `compactHtmlForVisual()`.
   - Sửa [ArticleEditor/index.tsx](file:///d:/Code/seoautomation/frontend/components/features/articles/ArticleEditor/index.tsx): chuẩn hóa HTML bằng `compactHtmlForVisual()` và lọc text node rỗng trước khi đổ ngược vào Lexical.
2. **Lỗi thiếu tham số `$workspaceId` ở Chatbot:** Bổ sung `?int $workspaceId = null` vào `ConversationController::resolveArticleImagesSet()`.

---

## 2. KẾT QUẢ KIỂM THỬ & CHẠY THỰC TẾ

### 2.1. Automated Tests & TypeCheck
- **Frontend (`npx tsc --noEmit`):** **Passed 100% (0 errors)**.
- **Backend Feature Tests:**
  - [HybridAIAndBrandAutomationTest.php](file:///d:/Code/seoautomation/backend/tests/Feature/HybridAIAndBrandAutomationTest.php): **5/5 passed (35 assertions)**.
  - Hồi quy `BrandKnowledgeTest`, `ChatbotSeoAutomationToolTest`, `BulkGenerationTest`: **32/32 passed**.
  - **Tổng cộng: 37/37 tests passed 100%**.

### 2.2. Kết quả chạy viết bài & tạo ảnh thực tế (Từ khóa: *"dịch vụ bảo vệ thành phố hcm"*)
- **Bài #16 (Tiêu chuẩn — `gpt-4.1-mini`):** 1.187 từ, 3.366 tokens, chi phí text thực tế ~**100 VNĐ**, đã có 1 ảnh đại diện + 3 ảnh minh họa (`http://localhost:3000/articles/16`).
- **Bài #17 (Chuyên sâu Pillar — `gpt-4.1`):** 1.782 từ, 4.901 tokens, chi phí text thực tế ~**715 VNĐ**, bảng so sánh + SOP 6 bước + checklist 8 câu hỏi + lưu ý pháp lý, đã có 1 ảnh đại diện + 3 ảnh minh họa (`http://localhost:3000/articles/17`).
- **Tài khoản đăng nhập local:** `admin@example.com` / `password` (`http://localhost:3000/login`).

---

## 3. LƯU Ý VẬN HÀNH & HẠNG MỤC GỢI Ý TIẾP THEO

1. **Triển khai Hosting / Queue:**
   - Hệ thống dùng 19 Queue Jobs + 3 Cron Scheduler (`seo:process-scheduled`, `seo:check-stalled`, `credit:process-cycles`).
   - Nếu chạy trên **cPanel shared hosting**: đổi `QUEUE_CONNECTION=database` và cấu hình 2 Cron Job mỗi phút (`queue:work database --stop-when-empty --max-time=55` và `schedule:run`).
   - Nếu thương mại hóa **SaaS / Bulk lớn**: khuyên dùng **VPS nhỏ (aaPanel/Docker + Redis + Supervisor)** cho Backend và **Vercel** cho Frontend Next.js.
2. **2 tối ưu nhỏ có thể làm tiếp ở phiên sau:**
   - Thêm câu cấm cứng trong `FactSheetExtractorService` không cho AI gắn hyperlink trỏ ra URL đối thủ Top 3 (chỉ chèn Internal Link của website doanh nghiệp).
   - Đồng bộ `AIResponseDTO::totalCostUsd()` đọc trực tiếp từ `config('ai_costs.models')` để số tiền hiển thị trong log khớp 100% với hóa đơn thực tế OpenAI/Gemini.
   - Bổ sung dropdown chọn nhanh `Chế độ ảnh (Stock / Hybrid / AI)` và `Chế độ viết (Standard / Pillar)` ngay trên màn hình `/bulk-generator` (hiện đã có cấp Workspace ở `/settings/ai-providers`).
