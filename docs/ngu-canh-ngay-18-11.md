# BÁO CÁO NGỮ CẢNH HỆ THỐNG & TIẾN ĐỘ CÔNG VIỆC (NGÀY 18/11/2026)

> **MỤC ĐÍCH TÀI LIỆU:**  
> File tài liệu này được cấu trúc để bất kỳ Agent nào (Antigravity / agy CLI) khi mở phiên làm việc mới chỉ cần đọc qua **duy nhất 1 file này** là nắm bắt trọn vẹn 100% kiến trúc dự án, luồng dữ liệu, các công việc đã giải quyết và các hạng mục đang làm dở dang để làm tiếp ngay lập tức, **tuyệt đối không cần tốn thời gian và token quét lại toàn bộ codebase**.

---

## 1. TỔNG QUAN DỰ ÁN & MỤC TIÊU SẢN PHẨM (SAAS SEO PLATFORM)

- **Tên dự án:** SEO Automation Platform (AuraSEO)
- **Mục tiêu kép của Khách hàng:**
  1. **Tự động hóa sản xuất nội dung SEO chất lượng cao** cho hệ thống website doanh nghiệp của chính chủ sở hữu.
  2. **Đóng gói và vận hành thương mại dưới mô hình SaaS B2B/B2C** thu phí thuê bao theo tháng (cần tính ổn định cao, chất lượng nội dung đạt chuẩn E-E-A-T, không lỗi vặt, tối ưu chi phí token AI).
- **Core Value Proposition:**
  - AI Multi-Agent Content Engine (Gemini 2.5 Pro, Claude, OpenAI).
  - Khái niệm **Skill = Hồ Sơ Doanh Nghiệp (Brand Knowledge & Industry Profile)**: Tùy chỉnh phong cách viết, kiến thức ngành (Nha khoa, Bất động sản, Thẩm mỹ viện, Luật, B2B SaaS...), chứng thực E-E-A-T, định hướng thương hiệu và danh sách từ cấm.
  - Tự động dệt liên kết nội bộ (Internal Link Weaver) theo cấu trúc Silo (Pillar ⇄ Cluster).
  - Tự động tạo ảnh WebP chuẩn SEO kèm thẻ ALT & Caption.
  - Tự động xuất bản và hẹn giờ đăng bài lên website WordPress qua REST API.

---

## 2. KIẾN TRÚC DỰ ÁN TOÀN DIỆN (SYSTEM ARCHITECTURE)

Dự án áp dụng mô hình phân tách độc lập Frontend và Backend theo chuẩn Enterprise:

```
seoautomation/
├── backend/                       # Laravel 12 Backend API & Multi-Agent Engine
│   ├── app/
│   │   ├── DTOs/                  # Data Transfer Objects strictly typed
│   │   │   ├── Chatbot/           # UserIntentDTO, ConversationContextDTO...
│   │   │   └── Article/           # ArticleGenerationDTO...
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/# Thin Controllers (chỉ validate & return Resource)
│   │   │   │   ├── Chatbot/       # ConversationController (Xử lý tương tác, đổi skill, viết bài preview)
│   │   │   │   ├── Article/       # ArticleController, ContentOptimizationController
│   │   │   │   ├── Bulk/          # BulkGenerationController, CampaignController
│   │   │   │   ├── Brand/         # BrandKnowledgeController
│   │   │   │   └── Analytics/     # AnalyticsController, SeoPerformanceController
│   │   │   └── Requests/          # Form Request Validation strictly typed
│   │   ├── Models/                # Eloquent Models
│   │   │   ├── Article.php        # Model bài viết (đã bổ sung brand_knowledge_id & relation)
│   │   │   ├── BrandKnowledge.php # Hồ sơ thương hiệu / Skill chuyên môn đa ngành
│   │   │   ├── Campaign.php       # Chiến dịch sản xuất bài viết
│   │   │   ├── BulkBatch.php      # Lô sản xuất bài viết hàng loạt
│   │   │   ├── CreditTransaction.php # Lịch sử tiêu thụ credit của người dùng
│   │   │   └── Workspace.php      # Multi-tenant workspace partition
│   │   ├── Services/              # Toàn bộ Business Logic nằm trong Service Pattern
│   │   │   ├── Chatbot/           # IntentParserService, ChatbotSeoAutomationService
│   │   │   ├── Article/           # ArticleWorkflowService, InternalLinkWeaverService
│   │   │   ├── Bulk/              # BulkArticleGeneratorService, SiloStructureBuilder
│   │   │   ├── BrandKnowledge/    # BrandKnowledgeService, IndustryDetectorService
│   │   │   └── Analytics/         # AnalyticsService (đã zero-fill 7-30 ngày, thống kê credit & articles)
│   │   └── Jobs/                  # Queue Jobs xử lý nền (GenerateArticleJob, SyncWordPressJob)
│   ├── database/migrations/       # Database Schema Migrations
│   ├── routes/api.php             # REST API Routes (/api/v1/...)
│   └── tests/                     # PHPUnit & Feature Test Suites
│
├── frontend/                      # Next.js 14+ App Router & Shadcn UI
│   ├── app/(dashboard)/           # Protected Dashboard Routes
│   │   ├── dashboard/page.tsx     # KPI metrics, Biểu đồ Sóng (AreaChart) & Cột (BarChart)
│   │   ├── chatbot/page.tsx       # AI Chatbot Assistant, Skill Quick Selector, Preview
│   │   ├── bulk-generator/page.tsx# Sản xuất hàng loạt, Canvas 8 bước, Cấu hình lô
│   │   ├── brand-knowledge/page.tsx # Quản lý Hồ sơ Thương hiệu & Skill đa ngành (Modal 4 tabs)
│   │   └── articles/              # Quản lý danh sách bài viết & chi tiết bài viết
│   ├── components/features/       # Feature-based Components
│   │   ├── chatbot/               # ChatMessageItem.tsx, ChatInputBox.tsx, SchedulePublishModal.tsx
│   │   ├── bulk/                  # AutomationFlowCanvas.tsx (Canvas 8 nodes đồng trục SVG)
│   │   └── brand/                 # BrandKnowledgeCard.tsx, BrandSelector.tsx
│   ├── hooks/                     # Custom TanStack Query Hooks (useChatbot, useBulk, useBrandKnowledge...)
│   └── lib/api/                   # Typed Axios API Client (client.ts, chatbot.ts, bulk.ts...)
│
└── docs/                          # Tài liệu kỹ thuật & Ngữ cảnh hệ thống
```

---

## 3. HƯỚNG DẪN KHỞI CHẠY & VẬN HÀNH (RUN GUIDE)

### 3.1. Yêu cầu môi trường
- PHP >= 8.2 (kèm extension: `pdo_mysql`, `curl`, `mbstring`, `openssl`, `redis`)
- Composer >= 2.x
- Node.js >= 18.x & npm / pnpm
- Cơ sở dữ liệu: MySQL 8.x hoặc PostgreSQL (Cấu hình trong `backend/.env`)
- Redis: Chạy nền cho Cache & Queue Horizon

### 3.2. Khởi chạy Backend (Laravel 12)
Mở Terminal 1 (tại thư mục gốc dự án):
```bash
cd backend

# Cài đặt dependencies (nếu chưa có)
composer install

# Chạy migration database (nếu có migration mới)
php artisan migrate

# Khởi chạy server API (Mặc định chạy tại http://127.0.0.1:8000)
php artisan serve
```

Chạy Queue Worker cho xử lý sản xuất bài viết nền:
Mở Terminal 2:
```bash
cd backend
php artisan queue:listen --tries=3
```

### 3.3. Khởi chạy Frontend (Next.js 14 App Router)
Mở Terminal 3:
```bash
cd frontend

# Cài đặt packages (nếu chưa có)
npm install

# Kiểm tra lỗi TypeScript nghiêm ngặt
npx tsc --noEmit

# Chạy dev server (Mặc định chạy tại http://localhost:3000)
npm run dev
```

### 3.4. Kiểm tra Unit Test & Feature Test Backend
Chạy các test suites quan trọng để xác nhận độ ổn định:
```bash
cd backend

# Test Chatbot & Skill Switching & Article Preview
php artisan test tests/Feature/ChatbotSeoAutomationToolTest.php

# Test In-Chat Interaction
php artisan test tests/Feature/InChatContentInteractionTest.php

# Test Sản xuất hàng loạt
php artisan test tests/Feature/BulkGenerationTest.php

# Test Hồ sơ thương hiệu (Brand Knowledge)
php artisan test tests/Feature/BrandKnowledgeTest.php
```

---

## 4. CÁC HẠNG MỤC ĐÃ HOÀN THÀNH XUẤT SẮC TRONG NGÀY 18/11/2026

### 4.1. Sửa lỗi Mũi tên chỉ lệch trên AutomationFlowCanvas (`/bulk-generator`)
- **Vấn đề trước đó:** Đường Bezier SVG và các socket cổng kết nối của 8 Nodes bị lệch trục Y (ảnh `uploaded_media_1794989063636.png`).
- **Giải pháp đã thực thi:** Tái cấu trúc file [AutomationFlowCanvas.tsx](file:///D:/Code/seoautomation/frontend/components/features/bulk/AutomationFlowCanvas.tsx). Đặt cả SVG lines và 8 Card Nodes vào chung một `Inner Canvas Viewport` (`min-w-[1180px] h-[370px]`) cùng hệ tọa độ `(0, 0)`.
- Cố định chiều cao Node `NODE_HEIGHT = 92px`, tâm socket đặt ở `top: 46px`. Đường nối hàng 1 ở `y = 90px`, hàng 2 ở `y = 290px`. Tâm socket tròn và mũi tên SVG đã trùng khớp 100% đồng trục Y.

### 4.2. Khái niệm "Skill = Hồ Sơ Doanh Nghiệp (Brand Knowledge)"
- **Bản chất nghiệp vụ:** Khách hàng định nghĩa mỗi Hồ sơ thương hiệu (Brand Knowledge: Nha khoa Smile Luxury, Bất động sản Sunshine...) là một **Skill**. Khi Chatbot kích hoạt Skill này, AI sẽ tự động ép phong cách viết, thuật ngữ chuyên môn E-E-A-T, cấu trúc chuẩn ngành và danh sách từ cấm theo đúng hồ sơ đó.
- **Backend Model & DTO:**
  - Thêm cột `brand_knowledge_id` vào Model [Article.php](file:///D:/Code/seoautomation/backend/app/Models/Article.php) và quan hệ `brandKnowledge(): BelongsTo`.
  - Thêm Intent `INTENT_SKILL_SWITCH = 'skill_switch'` vào [UserIntentDTO.php](file:///D:/Code/seoautomation/backend/app/DTOs/Chatbot/UserIntentDTO.php).
  - Nâng cấp [IntentParserService.php](file:///D:/Code/seoautomation/backend/app/Services/Chatbot/IntentParserService.php) để nhận diện tự nhiên các câu lệnh: `"dùng skill [tên]"`, `"/skill [tên]"`, hoặc câu lệnh kết hợp đổi skill + yêu cầu viết bài.
  - Nâng cấp [ConversationController.php](file:///D:/Code/seoautomation/backend/app/Http/Controllers/Api/V1/Chatbot/ConversationController.php):
    - Phương thức `handleSkillSwitchInteraction` lưu ngữ cảnh Skill vào `conversations.context_summary` dạng `"Skill: [Name] [ID:X]"`.
    - Trích xuất `brand_knowledge_id` tự động và nạp vào hàm `createSeoArticleFromChat`, lưu `brand_knowledge_id` vào bản ghi `Article` và `media_plan`.
  - **Kết quả kiểm thử:** `ChatbotSeoAutomationToolTest` passed 13/13 tests (137 assertions).

### 4.3. Sửa lỗi Dashboard biểu đồ cột & gợn sóng chỉ hiển thị 1 ngày
- **Nguyên nhân cốt lõi:**
  1. Trong Database, bảng `credit_transactions` chỉ có dữ liệu của ngày hôm nay, khiến câu lệnh `groupByRaw('DATE(created_at)')` chỉ trả về đúng 1 phần tử.
  2. Khi mảng chỉ có 1 phần tử, Recharts AreaChart bị xẹp gãy đường cong, BarChart chỉ có 1 cột trơ trọi.
- **Giải pháp đã thực thi:**
  - Tại [AnalyticsService.php](file:///D:/Code/seoautomation/backend/app/Services/Analytics/AnalyticsService.php): Khởi tạo mảng `$dailyMap` tự động zero-fill liên tục từ 7 đến 30 ngày gần nhất. Đồng thời bổ sung query dữ liệu từ bảng `Article` theo ngày để bù đắp các ngày có tạo bài nhưng chưa phát sinh credit transaction.
  - Tại [dashboard/page.tsx](file:///D:/Code/seoautomation/frontend/app/(dashboard)/dashboard/page.tsx): Thêm bộ lọc `useMemo` chuẩn hóa `chartDisplayData` luôn đảm bảo tối thiểu 7 đến 10 ngày liên tục, hiển thị sóng mượt mà và cột đầy đủ.
  - Đã chạy test thực tế: Trả về chuẩn xác chuỗi 10 ngày từ `2026-11-09` đến `2026-11-18`.

### 4.4. Tối ưu giao diện Modal Hồ sơ Doanh nghiệp mới (`/brand-knowledge`)
- Khắc phục triệt để lỗi giao diện bị chật hẹp, chữ các tab bị chồng chéo đè lên nhau (ảnh `uploaded_media_1794969206054.png`).
- File [page.tsx](file:///D:/Code/seoautomation/frontend/app/(dashboard)/brand-knowledge/page.tsx) đã được nâng cấp với Dialog rộng rãi: `w-[96vw] sm:max-w-4xl lg:max-w-5xl rounded-3xl p-6 sm:p-7`, Tabs chia lưới responsive `grid-cols-2 sm:grid-cols-4` rõ ràng, hiện đại.

---

## 5. HẠNG MỤC CÔNG VIỆC DỞ DANG CẦN LÀM TIẾP (NGÀY MAI)

Dưới đây là 2 khối công việc cụ thể đã được người dùng yêu cầu chi tiết trong tin nhắn gần nhất:

### KHỐI 1: TỐI ƯU GIAO DIỆN CHATBOT & NÚT CHỌN SKILL, QUẢN LÝ XUẤT BẢN

#### 1. Thanh chọn Skill nhanh (Skill Quick Selector Bar) trong Chatbot
- **Vị trí hiển thị:** Nằm ngay phía trên thanh nhập liệu tin nhắn `ChatInputBox` trong [frontend/app/(dashboard)/chatbot/page.tsx](file:///D:/Code/seoautomation/frontend/app/(dashboard)/chatbot/page.tsx).
- **Yêu cầu giao diện & hành vi:**
  - Nạp danh sách các hồ sơ thương hiệu (`brandKnowledgeList` từ hook `useBrandKnowledge()`).
  - Hiển thị danh sách các nút bấm Pill bo tròn:
    - Nút 1: `⚙️ Mặc định (Website)` (Active khi chưa chọn skill riêng).
    - Nút 2, 3...: `🌟 [Tên Brand] (Ví dụ: Nha Khoa Smile Luxury, BĐS Sunshine)`.
    - Nút cuối: `+ Thêm Skill` (Chuyển nhanh sang trang `/brand-knowledge`).
  - Khi người dùng bấm 1-click vào nút Skill nào:
    - Giao diện highlight viền tím/gradient cho nút đó.
    - Lưu `selectedBrandKnowledgeId` vào state.
    - Tự động gửi message kích hoạt Skill lên Chatbot hoặc gắn `brand_knowledge_id` vào request chat tiếp theo.
    - Nếu không bấm thì mặc định dùng hồ sơ ban đầu của website.

#### 2. Thẻ hiển thị bài viết tạo từ Chatbot (`article_preview`)
- **Vị trí sửa:** Trong [frontend/components/features/chatbot/ChatMessageItem.tsx](file:///D:/Code/seoautomation/frontend/components/features/chatbot/ChatMessageItem.tsx).
- **Yêu cầu hiển thị thông tin:**
  - **Thời gian tạo:** Hiển thị rõ ràng ngày và giờ tạo bài viết: `🕒 Thời gian tạo: [Giờ:Phút • Ngày/Tháng/Năm]` (dựa vào `created_at` của article).
  - **Skill áp dụng:** Hiển thị badge: `🎯 Skill: [Tên Brand / Ngành nghề]` để người dùng biết bài viết này tuân theo phong cách của thương hiệu nào.
- **2 Nút hành động trực tiếp:**
  - **Nút "🚀 Đăng ngay lên WordPress":**
    - Click phát gọi API duyệt & xuất bản bài viết ngay lập tức (`/articles/{id}/approve-publish`).
    - Hiển thị loading spinner, thông báo toast thành công và cập nhật trạng thái bài sang `published`.
  - **Nút "⏰ Hẹn giờ đăng (Chọn giờ)":**
    - Click mở một Modal Dialog nhỏ (`SchedulePublishModal.tsx`):
      - Date Picker (Chọn ngày đăng).
      - Time Picker (Chọn giờ:phút đăng).
      - Nút xác nhận "Lên lịch xuất bản": Gọi API cập nhật `scheduled_at` và chuyển trạng thái bài viết thành `scheduled`.

---

### KHỐI 2: TỐI ƯU SẢN XUẤT HÀNG LOẠT (`/bulk-generator`) & KẾT NỐI FLOW THỰC TẾ

#### 1. Kết nối nút "⚡ VIẾT NGAY TOÀN BỘ (SẢN XUẤT THỰC TẾ)" vào Canvas
- **Vấn đề người dùng phản hồi:** Hiện tại Canvas Flow 8 bước chuyển động rất đẹp nhưng chỉ là animation mô phỏng (`setTimeout`), bấm chạy xong không có bài nào được tạo trong database! Người dùng muốn: **"Đã có từ khóa, số lượng bài theo chiến dịch và chủ đề chính rồi, tui muốn viết ngay là phải viết ngay, chạy là phải chạy tự động thật"**.
- **Giải pháp cần triển khai:**
  - Trong [AutomationFlowCanvas.tsx](file:///D:/Code/seoautomation/frontend/components/features/bulk/AutomationFlowCanvas.tsx) & [bulk-generator/page.tsx](file:///D:/Code/seoautomation/frontend/app/(dashboard)/bulk-generator/page.tsx):
  - Bổ sung nút hành động chính: **"⚡ Viết Ngay Toàn Bộ (Sản Xuất Thực Tế)"**.
  - Khi click:
    - Gọi API backend (`apiClient.post('/campaigns/{id}/start')` hoặc API khởi tạo `bulk-batch`).
    - Lấy danh sách Job/Bài viết thật được sinh ra trong DB.
    - Canvas lắng nghe sự kiện tiến độ thật (qua polling hoặc status query) để kích hoạt sáng lần lượt các Node tương ứng với tiến độ thực tế: SERP Crawler -> Dàn ý -> Viết bài -> Dệt liên kết nội bộ -> Tạo ảnh WebP -> Đăng WP.
    - Terminal log bên dưới hiển thị log thật của bài viết đang tạo.
  - Thêm một banner chú thích ngắn gọn, trang nhã giải thích ý nghĩa của Canvas: *"Hệ thống giám sát tự động hóa 8 công đoạn sản xuất nội dung theo kiến trúc Silo Pillar-Cluster & WordPress Sync"*.

#### 2. Cấu hình "Số lượng từ tối đa" & Tối ưu chi phí Token
- **Yêu cầu của người dùng:** *"Phải có cấu hình chọn số lượng từ tối đa, nếu ko chọn thì phải chạy sao mà tối ưu seo và chi phí nhất"*.
- **Triển khai trong Tab Cấu hình Lô Bài Viết (`bulk-generator/page.tsx`):**
  - Thêm Select/Radio Group cấu hình độ dài bài viết:
    1. **Tùy chọn Mặc định (Khuyên dùng):** `🎯 Tối ưu SEO & Tiết kiệm chi phí nhất (AI Tự động tính toán ~1.200 - 1.600 từ, tiết kiệm 40% chi phí Token)` -> Nếu người dùng không chọn gì thì mặc định chạy tùy chọn này.
    2. `📄 Ngắn gọn - Súc tích (800 - 1.200 từ)`: Dành cho tin tức nhanh, sản phẩm.
    3. `📑 Tiêu chuẩn SEO (1.200 - 1.800 từ)`: Dành cho bài blog kiến thức, cẩm nang.
    4. `📚 Chuyên sâu (1.800 - 2.500 từ)`: Dành cho hướng dẫn chi tiết A-Z, đánh giá so sánh.
    5. `🏛️ Pillar Page Trụ cột (2.500 - 3.500+ từ)`: Dành cho bài trụ cột kết nối cụm chủ đề Silo.
    6. `⚙️ Tùy chỉnh số từ`: Cho phép nhập số từ tối đa mong muốn.

#### 3. Bật sẵn Dệt liên kết nội bộ chuẩn SEO Silo (Internal Link Weaver)
- Thêm checkbox/switch luôn được bật mặc định:
  - `🔗 Tự động dệt liên kết nội bộ chuẩn SEO Silo (Internal Link Weaver giữa bài Pillar và Cluster)`.
  - Đảm bảo backend tự động quét các bài viết cùng campaign/category để dệt anchor text tự nhiên và chèn link ngữ cảnh chéo.

#### 4. Tùy chọn xuất bản linh hoạt
- Cho phép người dùng chọn 1 trong 3 chế độ:
  - `🚀 Đăng ngay lên WordPress`: Viết xong bài nào xuất bản ngay bài đó.
  - `⏰ Tự động lên lịch theo ngày hẹn (Scheduled)`: Xuất bản giãn cách theo Cadence (ví dụ: 2 bài/ngày vào khung giờ vàng 8h và 14h).
  - `💾 Lưu bản nháp (Draft)`: Để biên tập viên rà soát thủ công trước khi bấm đăng.

---

## 6. LƯU Ý KỸ THUẬT & QUY TẮC BẮT BUỘC (ENGINEERING RULES)

Khi tiếp tục thực hiện vào ngày mai, Agent cần tuân thủ nghiêm ngặt các quy tắc từ `AGENTS.md`:
1. **Tuyệt đối không xóa business logic cũ, không xóa endpoint API hay thay đổi schema DB mà không có lý do.**
2. **Frontend:**
   - Luôn sử dụng TypeScript strict, kiểm tra `npx tsc --noEmit` trước khi kết thúc task.
   - Giữ nguyên cấu trúc component tái sử dụng, dùng `lucide-react`, `shadcn/ui`, `TailwindCSS`.
   - Giữ nguyên giao diện Canvas 8 bước đẹp mắt đã căn chỉnh đồng trục chuẩn xác.
3. **Backend:**
   - Tuân thủ Service Pattern & Thin Controller. Mọi logic gọi AI hay dệt link phải nằm trong Services.
   - Đảm bảo các test suites `ChatbotSeoAutomationToolTest`, `BulkGenerationTest`, `BrandKnowledgeTest` luôn pass 100%.

---

*Tài liệu được tổng hợp và lưu trữ tự động vào ngày 18/11/2026 bởi Antigravity AI Assistant.*
