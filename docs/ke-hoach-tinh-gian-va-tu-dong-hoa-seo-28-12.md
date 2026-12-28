# KẾ HOẠCH TINH GIẢN & NÂNG CẤP TỰ ĐỘNG HÓA SEO KHÉP KÍN (28/12/2026)

> **Mục tiêu cốt lõi:** Chuyển AuraSEO từ hệ thống "nhiều công cụ rời rạc, nhiều thao tác thủ công" thành **Hệ thống SEO Autopilot Khép Kín (Closed-Loop SEO Operating System)** — tối giản thao tác xuống mức tối thiểu, chất lượng bài viết đạt chuẩn **10/10** (chuẩn Google People-First + không mùi AI), và khép kín vòng lặp **Quét & Nạp Tri Thức → Tự Viết & Tự Đăng Theo Giờ → Quản Trị Mạng Lưới Liên Kết → Claude Phân Tích GA4/GSC → Trợ Lý Aura Tự Đề Xuất & Tác Động Ngược Vào Hệ Thống**.

---

## PHẦN 1: DANH SÁCH LỖI PHÁT HIỆN TỪ KIỂM THỬ E2E (28/12/2026)

> Kết quả quét thực tế 25+ trang trên `http://localhost:3000`: **100% API Backend (`http://localhost:8000/api/v1/*`) trả `200 OK`**, không có lỗi 4xx/5xx. Các lỗi cần sửa dứt điểm trước khi tinh giản:

| # | Mức độ | Khu vực / Route | Mô tả lỗi | Hướng xử lý |
|---|---|---|---|---|
| 1 | **CRITICAL (FAIL)** | `/content-studio/[id]` & `/articles/[id]/edit` | Bấm nút `Content Studio` hoặc truy cập `/content-studio/1` bị **redirect loop** quay ngược về `/articles/1/edit`. | Gộp hẳn thanh SEO Score / QA / Auto-fix vào 1 màn hình biên tập duy nhất (`/articles/[id]`), bỏ route `/content-studio/[id]` và nút vòng lặp. |
| 2 | **HIGH** | `/dashboard` & `/analytics/usage` | Hiển thị nhầm **Credit thành USD**: `AI COST` / `Ngân sách AI tháng` hiển thị `$180.0000 / $100.00`, trong khi tổng chi phí AI thật từ các job là `$0.1469` (đúng như `/admin` hiển thị). | Tách rõ 2 chỉ số trên Backend API `/analytics/usage` & Frontend: `credit_used / credit_limit` (đơn vị Credit) và `ai_cost_usd` (đơn vị `$`). |
| 3 | **HIGH** | `/rank-tracker` | Toàn bộ Base UI `<Select>` (bộ lọc + modal thêm từ khóa) hiển thị **raw value** (`"1"`, `"all"`, `"vn"`, `"desktop"`, `"daily"`) thay vì nhãn tiếng Việt. | Map rõ `value -> label` trong `<SelectValue>` cho các dropdown trên trang Rank Tracker. |
| 4 | **MEDIUM** | `(dashboard)` layout & `(admin)` layout | **React Hydration Mismatch** trên mọi trang: `<AvatarFallback>` server render `"U"`, client render `"AU"`; `AdminLayout` server render spinner, client render `<header>`. | Dùng state `mounted` (`useEffect`) hoặc giá trị khởi tạo đồng nhất giữa SSR & CSR cho Avatar và Auth Guard. |
| 5 | **MEDIUM** | `/keywords` & `/bulk-generator` | (a) Nhiều từ khóa kẹt trạng thái `"AI đang viết"` (nút `Viết lại` bị khóa) dù bài viết tương ứng đã `"Đã duyệt"`. (b) Tab `Lịch Sử Lô` hiển thị lô `Hoàn thành` nhưng tiến độ `0%`. | Đồng bộ trạng thái `KeywordStatus::COMPLETED` khi bài hoàn tất/duyệt; tính lại `progress_percentage` của `BulkBatch` khi status = `completed`. |
| 6 | **LOW** | Nhiều trang (`Dashboard`, `Analytics`, `Bulk`, `AI Providers`, `Multi-channel`) | (a) Recharts cảnh báo `width(-1)/height(-1)` khi mount. (b) Một số API gọi lặp 2–3 lần khi vào trang (`/bulk-generator`, `/internal-links`, `/chatbot`, `/settings/ai-providers`). (c) Typo `gemini-2.5-flashxử lý` ở `/settings/ai-providers`. (d) Modal WordPress bị autofill username/password. | Set `minWidth={0}` / mount-guard cho `ResponsiveContainer`; chuẩn hóa React Query `staleTime` & bỏ `useEffect` fetch thừa; sửa typo & thêm `autoComplete="new-password"`. |

---

## PHẦN 2: KẾ HOẠCH TINH GIẢN GIAO DIỆN & GỘP CHỨC NĂNG (GIẢM 70% THAO TÁC)

### 2.1. Rút gọn Sidebar từ ~18 mục xuống còn 6 mục cốt lõi

| Mục Sidebar mới | Gộp từ các trang cũ | Vai trò duy nhất, dễ hiểu |
|---|---|---|
| **1. Trung tâm SEO (Dashboard)** | `/dashboard` + `/analytics` (GSC/GA4) + `/rank-tracker` (tóm tắt) + **Claude SEO Analyst** | Mở lên thấy ngay tình hình SEO thật: Traffic GA4/GSC, bài đang lên/xuống, và danh sách **Đề xuất 1-Click của Trợ lý Aura**. |
| **2. Trợ lý AI Aura** | `/chatbot` | Hội thoại thông minh có quyền đọc dữ liệu GA4/GSC, ra lệnh viết bài nhanh, duyệt/áp dụng đề xuất SEO trực tiếp bằng chat. |
| **3. Kho Tri Thức & Website** | `/websites` + `/wordpress` + `/multi-channel` + `/brand-knowledge` | Quét link website → tự nạp Kho Tri Thức (giọng văn, sản phẩm, USP, bài viết hiện có) + quản lý kết nối xuất bản đa kênh. |
| **4. Từ khóa & Đối thủ** | `/keywords` + `/keywords/research` + `/keywords/clusters` + `/keywords/import` + `/competitor/serp` + `/competitor/content-gap` | 1 trang duy nhất chia 3 Tab gọn: **Từ khóa & Cụm Silo** · **Khám phá AI** · **Phân tích Đối thủ**. |
| **5. Sản xuất & Mạng lưới Link** | `/articles` + `/articles/[id]` (gộp View+Edit+QA) + `/bulk-generator` + `/campaigns` (gộp vào Lịch tự động) + `/internal-links` (+ **External Links**) | Quản lý toàn bộ bài viết, **Lịch viết & đăng tự động theo giờ**, và **Bản đồ mạng lưới Internal & External Link**. |
| **6. Cài đặt** | `/settings/subscription` (+ `/analytics/usage`) + `/settings/ai-providers` + `/settings/schedules` | Gói cước & Credit/Chi phí AI · Cấu hình AI Providers (Hybrid Routing) · Cấu hình Giờ chạy & Hành lang an toàn Autopilot. |

### 2.2. Các thành phần chuyển chỗ / ẩn khỏi giao diện user thường
- **`/queue` (Queue Monitor / Dead Letter Queue):** Chuyển hẳn vào khu `/admin` (chỉ Admin/DevOps cần xem). Với user thường, chỉ hiện thanh tiến độ realtime gọn gàng ngay trên bài viết hoặc Lịch chạy.
- **`/notifications`:** Thay vì 1 trang riêng, chuyển thành **Chuông thông báo (Dropdown Popover)** ở góc trên phải màn hình (kèm link bấm thẳng vào bài viết / đề xuất của Aura).
- **`/content-studio/[id]`:** Gỡ bỏ route trùng lặp; đưa thẳng sidebar Điểm SEO + QA Report + Auto-fix + Nút Xuất bản vào màn hình `/articles/[id]`.
- **`/campaigns`:** Gộp khái niệm Campaign vào **Lịch Sản Xuất Tự Động (Autopilot Schedule)** để người dùng không bị nhầm giữa *Campaign*, *Topic Cluster* và *Bulk Batch*.

---

## PHẦN 3: NÂNG CẤP CHẤT LƯỢNG BÀI VIẾT LÊN CHUẨN 10/10 (ZERO-AI-FEEL)

Hiện tại pipeline 4 bước (Outline → Viết bài Claude Sonnet 4.6 → SEO Meta + FAQ → QA) đạt khoảng **8.3/10**. Để nâng lên **10/10** (chuẩn SEO Google 2026 + đọc như chuyên gia thật + tỷ lệ bị quét AI cực thấp):

1. **Tiêm "Chất liệu đời thực" từ Kho Tri Thức (Anti-Generic & E-E-A-T):**
   - Mỗi bài viết tự động kéo dữ liệu thực tế từ **Kho Tri Thức đã quét từ website** (tên dịch vụ thật, bảng giá thật, chính sách bảo hành, case study, địa chỉ/quy trình thực tế của doanh nghiệp) đưa vào `fact_sheet_block`.
   - Cho phép (không bắt buộc) người dùng thả nhanh 1–2 dòng *"Góc nhìn/kinh nghiệm riêng"* khi muốn viết bài trụ cột (Pillar).
2. **Đa dạng cấu trúc & Diệt sạch "dấu vân tay AI" trong `GoogleSeoPolicyService`:**
   - Mở rộng danh sách cấm mẫu câu AI: cấm lạm dụng cấu trúc song song kiểu *"Không chỉ giúp X, mà còn mang lại Y"*, *"Bên cạnh đó..."*, *"Ngoài ra..."*, *"Tóm lại, có thể thấy..."*.
   - Cho phép độ dài các H2 linh hoạt theo trọng số nội dung (không chia đều máy móc), xen kẽ câu ngắn dứt khoát (5–8 từ) với đoạn phân tích sâu để tăng **Burstiness** (nhịp văn tự nhiên của người thật).
   - Chọn ngẫu nhiên/theo Intent 1 trong 4 khung bài (Hướng dẫn thực chiến / So sánh chuyên sâu / Giải đáp & Case Study / Bảng giá & Kinh nghiệm chọn) thay vì 1 khuôn cố định.
3. **Tự động hoàn thiện On-Page 100% trong Pipeline (Không để bài "trần"):**
   - **Tự động chèn Internal Links ngữ cảnh:** Bước hậu xử lý tự tìm 2–5 bài liên quan trong cùng website (ưu tiên bài Pillar và bài cùng cụm Silo) để chèn anchor text tự nhiên ngay trong nội dung HTML.
   - **Tự động chèn External Links uy tín (1–2 link/bài):** Chọn nguồn tham khảo uy tín theo ngành (Wikipedia, bộ/ngành, nghiên cứu chuẩn, docs chính thức — kiểm tra HTTP 200 trước khi chèn) để tăng tín hiệu E-E-A-T.
   - **Tự động chèn Ảnh minh họa + ALT chuẩn SEO:** Dùng Stock (Pexels/Unsplash) hoặc AI Image theo cấu hình, tự sinh thẻ `<figure><img><figcaption>` + thuộc tính `alt` mô tả đúng ngữ cảnh H2.
4. **Vòng lặp Tự Sửa Lỗi QA (Self-Healing QA Gate):**
   - Nếu `QAValidationAgent` chấm `< 90` hoặc phát hiện lỗi nghiêm trọng (thiếu H3, thiếu Direct Answer, sai số liệu, dính từ cấm Brand) → hệ thống **tự động gửi đúng danh sách lỗi** cho bước Auto-Fix xử lý lại tối đa 1–2 lần trước khi đánh dấu hoàn thành. User chỉ nhận bài **đã đạt ≥ 90–98/100**.

---

## PHẦN 4: KIẾN TRÚC TỰ ĐỘNG HÓA KHÉP KÍN (CLOSED-LOOP SEO AUTOPILOT)

```mermaid
flowchart LR
    A["1. Quét Link Website<br/>(Sitemap / URL Crawler)"] --> B["Kho Tri Thức &<br/>Danh Mục Bài Viết"]
    B --> C["2. Viết Bài 10/10 &<br/>Đăng Tự Động Theo Giờ"]
    C --> D["3. Mạng Lưới Link<br/>(Internal + External Graph)"]
    D --> E["4. Đồng Bộ GA4 + GSC<br/>(Dữ Liệu SEO Thực Tế)"]
    E --> F["5. Claude API<br/>SEO Data Analyst"]
    F --> G["Dashboard Chỉ Huy SEO<br/>(Lên / Xuống / Cơ Hội)"]
    F --> H["6. Trợ Lý AI Aura<br/>(Action Engine)"]
    H -->|"Điều chỉnh ưu tiên &<br/>tần suất lịch chạy"| C
    H -->|"Tự cập nhật / Refresh<br/>bài tụt hạng & tăng CTR"| C
    H -->|"Kéo Internal Link từ<br/>bài Top sang bài cận Top"| D
```

### Module 1: Quét Link & Tự Động Nạp Kho Tri Thức (Auto-Crawl Knowledge Base)
- **Thao tác user:** Chỉ cần dán URL website (vd: `https://nhakhoasmile.vn`) hoặc URL sitemap (`sitemap.xml`) → bấm **Quét & Nạp Tri Thức**.
- **Hệ thống tự làm (Background Job):**
  1. Quét `sitemap.xml` / menu chính / trang chủ / trang giới thiệu / trang dịch vụ / bảng giá / blog hiện có.
  2. Trích xuất danh sách toàn bộ bài viết đang có trên web (URL, Title, H1/H2, từ khóa chính, Internal Links & External Links hiện hữu) để lập **Bản đồ nội dung gốc**.
  3. Dùng AI tổng hợp tự động vào `BrandKnowledgeBase`: Tên thương hiệu, Giọng văn đặc trưng, Danh mục sản phẩm/dịch vụ, USP, Bảng giá tham khảo, Khách hàng mục tiêu, Ngành nghề & mức YMYL.
  4. Lưu **Knowledge Chunks / Fact Sheet** (có trích dẫn nguồn URL gốc trên web của khách) để mỗi khi viết bài mới, AI bám sát thông tin thật 100%, không bịa đặt.
  5. Cho phép hẹn lịch **tự động quét lại định kỳ (tuần/tháng)** để cập nhật sản phẩm/bài mới trên web.

### Module 2: Viết Bài & Đăng Bài Tự Động Theo Giờ Setup (Scheduled Autopilot)
- **Thao tác user:** Chọn Website → Thiết lập 1 lần:
  - **Khung giờ vàng xuất bản** (vd: `08:30`, `14:00`, `20:00` theo múi giờ VN `Asia/Ho_Chi_Minh`).
  - **Tần suất** (vd: `1 bài/ngày`, `3 bài/tuần` vào Thứ 2–4–6).
  - **Chế độ duyệt (Autopilot Mode):**
    - `Gợi ý (Manual)`: Tự viết xong để nháp, chờ user duyệt.
    - `Bán tự động (1-Click)`: Tự viết, tự QA ≥ 90, gửi thông báo để user bấm 1 nút duyệt.
    - `Tự động toàn phần (Full-Auto)`: Tự viết → Tự QA ≥ 90 → Tự chèn Internal/External Link + Ảnh → Tự đăng đúng giờ lên WordPress/CMS → Tự ping Google Index.
- **Cơ chế kỹ thuật:** Laravel Scheduler chạy mỗi phút/5 phút kiểm tra `scheduled_publish_at <= now()` kết hợp Distributed Lock (Redis) và hàng đợi Retry chống đăng trùng.

### Module 3: Mạng Lưới Liên Kết Nội Bộ & External Link (Unified Link Intelligence)
Nâng cấp trang `/internal-links` thành **Trung tâm Quản trị Liên kết (Internal & External Link Graph)**:
- **Tab 1 — Bản đồ Mạng Lưới (Interactive Graph):**
  - Hiển thị trực quan toàn bộ nút bài viết: **Pillar** (nút to), **Cluster/Vệ tinh**, **Bài mồ côi (Orphan - màu đỏ)**, **External Domains (nút viền đứt)**.
  - Bấm vào bất kỳ bài nào thấy ngay: *Bao nhiêu link trỏ tới (Inbound)*, *Bao nhiêu link trỏ đi (Outbound Internal)*, *Bao nhiêu External Link*, và *Hiệu suất traffic từ GSC/GA4*.
- **Tab 2 — Quản trị Internal Links:**
  - Tự động phát hiện bài mồ côi & gợi ý chèn link theo ngữ nghĩa (kèm đoạn văn trước/sau).
  - Nút **1-Click Tự Chèn & Đồng Bộ Lên Web** (tự cập nhật nội dung trực tiếp lên WordPress qua REST API).
- **Tab 3 — Quản trị External Links (Mới):**
  - Liệt kê toàn bộ link ra ngoài trên website: domain đích, số bài đang trỏ, thuộc tính `dofollow`/`nofollow`/`sponsored`, trạng thái HTTP (`200 OK` / `404 Broken` / `301 Redirect`).
  - Cảnh báo tự động khi phát hiện **Broken External Link (404)** hoặc bài viết trỏ quá nhiều link `dofollow` ra ngoài gây thất thoát Link Juice.

### Module 4: Claude API — Chuyên Gia Phân Tích Dữ Liệu GA4 & GSC + Dashboard Thực Chiến
- **Kết nối & Đồng bộ dữ liệu thật:**
  - Tích hợp OAuth **Google Search Console (GSC)** & **Google Analytics 4 (GA4)** theo từng website, tự động kéo dữ liệu hàng ngày (clicks, impressions, CTR, average position theo query & page; sessions, engaged sessions, engagement rate, avg duration, conversions theo landing page).
- **Vai trò chuyên biệt của Claude API (`SeoDataAnalystAgent`):**
  - Chạy định kỳ (hàng ngày/tuần hoặc khi bấm *Phân tích ngay*) trên tập dữ liệu tổng hợp 7/28/90 ngày từ GA4 + GSC (so sánh kỳ này vs kỳ trước).
  - Phân loại tự động toàn bộ bài viết thành **5 nhóm hành động rõ ràng**:
    1. **Đang LÊN mạnh (Winners):** Clicks/vị trí tăng tốt → tận dụng làm nguồn truyền Internal Link và nhân rộng chủ đề vệ tinh.
    2. **Đang XUỐNG (Traffic Decay):** Clicks giảm >20% hoặc tụt >3 bậc trong 28 ngày → đưa vào danh sách ưu tiên **Content Refresh**.
    3. **Cận Top 3 (Striking Distance — Vị trí #4–#12):** Chỉ cần đẩy nhẹ Internal Link + tối ưu đoạn Direct Answer/FAQ là bứt lên Top 3.
    4. **Impressions cao nhưng CTR thấp:** Google đã cho hiển thị nhiều nhưng tiêu đề/meta kém hấp dẫn → ưu tiên tối ưu lại `seo_title` & `seo_description`.
    5. **Ăn thịt từ khóa (Keyword Cannibalization):** 2+ URL cùng tranh 1 từ khóa chính → đề xuất gộp bài hoặc điều chỉnh lại hướng từ khóa.
- **Dashboard Chính (Command Center):**
  - Tầng trên: 4 KPI thực tế từ GA4 & GSC (Organic Clicks, Impressions, Vị trí TB, Chuyển đổi/Sessions) + Biểu đồ xu hướng.
  - Tầng giữa: **Bản tin tóm tắt bằng tiếng Việt từ Claude Analyst** ("Tuần này website tăng/giảm vì sao, 3 điểm sáng, 3 cảnh báo đỏ") + Bảng **Top Bài Đang Lên / Top Bài Đang Xuống**.
  - Tầng dưới: **Hộp Đề Xuất Hành Động của Trợ Lý Aura** (mỗi thẻ có nút `Xem chi tiết` và `Áp dụng 1-Click`).

### Module 5: Trợ Lý AI Aura — Bộ Máy Tác Động Ngược Vào Hệ Thống (Action Engine)
Điểm khác biệt lớn nhất giúp hệ thống **thực sự tự động hóa**: Aura không chỉ tư vấn suông mà có **quyền thực thi hành động (Tool-Calling / Action Proposals)** có kiểm soát lên toàn bộ hệ thống:

1. **Tác động vào Lịch chạy tự động (Dynamic Schedule Optimization):**
   - Thấy cụm chủ đề A đang có CTR & chuyển đổi cao trên GA4 → Aura đề xuất (hoặc tự động) **thêm 3–5 từ khóa vệ tinh** của cụm A vào hàng đợi lịch xuất bản tuần tới và đẩy lên ưu tiên cao.
   - Thấy tỷ lệ bài nháp/lỗi nhiều hoặc nhóm chủ đề B không hiệu quả → đề xuất tạm giảm tần suất cụm B.
2. **Tự động Cập nhật / Làm mới bài viết (Auto Content Refresh):**
   - Với bài thuộc nhóm **Traffic Decay** hoặc **CTR thấp**: Aura tự lấy dữ liệu query thật từ GSC (những từ khóa người dùng đang tìm mà bài chưa trả lời sâu) → sinh bản cập nhật (cập nhật Title/Meta tăng CTR, bổ sung H2/H3 thiếu, cập nhật số liệu năm mới, thêm FAQ).
   - Hiển thị **Diff Trước/Sau** cho người dùng bấm **1-Click Cập Nhật Lên Web** (hoặc tự động cập nhật nếu bật Full-Auto).
3. **Tự động Tối ưu Mạng Lưới Liên Kết:**
   - Aura tự đề xuất kéo Internal Link từ các bài **Winners** (đang có traffic cao) trỏ sang các bài **Striking Distance** (đang ở top #4–#10) bằng anchor text sát với query GSC.
4. **Tương tác trực tiếp qua Chat Aura:**
   - User có thể nhắn: *"Tuần này có bài nào tụt traffic không? Tự refresh giúp anh 2 bài nặng nhất và hẹn đăng lại lúc 9h sáng mai"* → Aura đọc GA4/GSC, lập kế hoạch và thực thi luôn.

---

## PHẦN 5: ĐỀ XUẤT NÂNG TẦM THÊM ĐỂ ĐẠT CHUẨN 10/10

1. **Hành lang an toàn Autopilot (Autopilot Guardrails & 1-Click Rollback):**
   - Lưu lịch sử phiên bản bài viết (`article_revisions`) mỗi lần Aura tự động refresh hoặc sửa Internal Link.
   - Nếu sau 14 ngày bài refresh bị tụt hạng thay vì tăng → hệ thống cảnh báo và cho phép **Rollback 1-Click** về bản cũ.
2. **Đo lường Hiệu Quả Sau Hành Động (Aura Impact Tracking):**
   - Mỗi lần Aura thực thi 1 hành động (Refresh bài, Sửa Meta CTR, Chèn Internal Link), hệ thống chụp snapshot chỉ số GSC/GA4 ngày T+0 và tự động đối chiếu ở **T+7, T+14, T+30** → hiển thị rõ: *"Hành động Refresh bài X của Aura đã giúp tăng +42% clicks và nhảy từ #8 lên #3"*.
3. **Tự động Ping Index (Google Indexing API / IndexNow):**
   - Ngay sau khi đăng bài mới hoặc cập nhật bài cũ theo giờ setup → tự động gửi tín hiệu ping để Google/Bing crawl nhanh hơn.
4. **Báo Cáo Điều Hành Tự Động (Weekly Executive Digest):**
   - Mỗi sáng Thứ 2 (hoặc theo lịch cài đặt), Claude tự tổng hợp 1 bản tin ngắn gọn gửi qua **Email / Telegram**: tình hình traffic tuần qua, bài nào vừa lọt Top 3, bài nào tụt cần chú ý, và link bấm duyệt nhanh đề xuất của Aura ngay trên điện thoại.
5. **Tối ưu Chi Phí AI (Smart Budget & Prompt Caching):**
   - Giữ Hybrid Routing: Gemini 2.5 Flash cho tác vụ nhẹ (Outline, Meta, QA, phân loại, quét link) + **Claude Sonnet 4.6** cho 2 việc đòi hỏi trí tuệ cao nhất (**Viết bài** & **Phân tích dữ liệu GA4/GSC**), kết hợp Prompt Caching để giữ chi phí cực thấp (~1.600đ/bài và chỉ vài trăm đồng cho mỗi phiên phân tích GA4/GSC).

---

## PHẦN 6: LỘ TRÌNH TRIỂN KHAI TỪNG GIAI ĐOẠN (ROADMAP)

> Nguyên tắc triển khai: Làm cuốn chiếu từng Phase, không phá vỡ API/logic hiện có, có test tự động + test trình duyệt sau mỗi Phase.

### Phase 0: Dọn Sạch 6 Lỗi E2E & Chốt Nền Ổn Định (1–2 ngày) — ✅ HOÀN TẤT
- [x] Fix redirect loop `/content-studio/[id]` (gộp vào `/articles/[id]`, bỏ nút vòng lặp).
- [x] Fix lỗi hiển thị `$180` Credit vs USD ở `/dashboard` & `/analytics/usage` (`CostTrackingService`, `QuotaCheckResultDTO`, `AnalyticsService`).
- [x] Fix `<Select>` raw value ở `/rank-tracker` (cả bộ lọc trang & modal thêm từ khóa).
- [x] Fix React Hydration Mismatch ở `(dashboard)` (`Header`) & `(admin)` (`AdminLayout`).
- [x] Đồng bộ trạng thái `Keyword` ("AI đang viết" → `completed`) và bổ sung `$appends = ['progress_percent']` cho `BulkBatch`.
- [x] Bỏ gọi lặp API trên `bulk-generator`, fix typo `gemini-2.5-flash xử lý`, thêm `autoComplete="new-password"` chống autofill.

### Phase 1: Tinh Giản UX & Gom Nhóm Giao Diện (2–3 ngày) — ✅ HOÀN TẤT
- [x] Rút gọn Sidebar còn **6 mục chính**; thêm tab `/admin/queue` vào Admin; biến `/notifications` thành chuông dropdown Popover trên Header.
- [x] Gộp màn hình Chi tiết + Sửa + SEO QA + Auto-fix + Xuất bản bài viết thành 1 màn hình duy nhất tại `/articles/[id]`.
- [x] Gộp cụm trang Từ khóa + Đối thủ (`KeywordSectionTabs`) và cụm Sản xuất + Lịch + Link + Đa kênh (`ProductionSectionTabs`).
- [x] Thêm thanh **"Viết nhanh 1-Click"** (`QuickWriteBar`, có ô nhập góc nhìn thực tế) ngay trên Dashboard & Kho bài viết.

### Phase 2: Nâng Cấp Pipeline Viết Bài 10/10 + Quét Link Nạp Tri Thức (3–4 ngày) — ✅ HOÀN TẤT
- [x] Nâng cấp `WebsiteBrandScannerService` thu thập thêm External Links & Content Inventory nạp vào `brand_knowledge.business_profile`.
- [x] Nâng cấp `GoogleSeoPolicyService` (chống mẫu câu AI sâu hơn, tối ưu Burstiness/Diversity, tiêm chất liệu thật, chuẩn External Link uy tín).
- [x] Nâng cấp `QAValidationJob` với **Self-Healing QA Gate** (tự Auto-Fix nếu `< 90`) và tự duyệt + xếp lịch đăng ở chế độ `full_auto`.
- [x] Hoàn thiện **Autopilot Guardrails & Khung Giờ Đăng Bài** (`website_automation_rules` migration, `ProcessAutopilotPublishingCommand` chạy mỗi 5 phút theo múi giờ VN, `AutoIndexingService` IndexNow ping, và UI cấu hình tại `/settings/schedules`).

### Phase 3: Mạng Lưới Internal & External Link Graph (2–3 ngày) — ✅ HOÀN TẤT
- [x] Tạo bảng `article_external_links`, model `ArticleExternalLink`, service `ExternalLinkAuditService` (trích xuất domain đích, `dofollow`/`nofollow`/`sponsored`, kiểm tra mã lỗi HTTP 404).
- [x] Nâng cấp API `GET /internal-links/external`, `POST /internal-links/external/scan`, gộp `external_nodes`/`external_edges` vào `GET /internal-links/graph` và bổ sung Tab **External Links & Check 404** + External Domains trên UI `/internal-links`.

### Phase 4: Claude SEO Data Analyst (GA4 + GSC) & Trợ Lý AI Aura Action Engine (4–5 ngày) — ✅ HOÀN TẤT
- [x] Xây dựng `ClaudeSeoDataAnalystService` kết nối dữ liệu thật **GA4 + GSC** phân loại 5 nhóm (`Winners`, `Declining`, `Striking Distance`, `Low CTR`, `Cannibalization`) và gọi **Claude Sonnet API** tổng hợp nhận định + kế hoạch hành động.
- [x] Xây dựng bảng `aura_action_proposals` & `AuraActionEngineService` (`AuraAutopilotController`): hỗ trợ **1-Click Áp Dụng** (tự làm mới bài viết, tự đẩy Internal Link, tự nạp từ khóa vệ tinh vào lịch chạy), **1-Click Rollback** (`previous_snapshot`), **Impact Tracking** (`baseline_metrics` T+7/14/30), và **Báo cáo SEO Tuần tự động** (`seo:send-weekly-digest` Thứ 2 08:00 VN).
- [x] Nâng cấp **Dashboard Chính** thành Trung tâm Chỉ huy SEO (`AuraCommandCenterWidget`) hiển thị trực tiếp GA4/GSC KPIs, phân tích Claude Analyst, bài đang Lên/Xuống và hộp đề xuất 1-Click của Aura.


---

## PHẦN 7: KẾT QUẢ KIỂM CHỨNG SAU TRIỂN KHAI (28/12/2026)

- **Backend Test Suite (`php artisan test`):** **428/428 PASS (3.634 assertions)** — bao gồm 4 test mới trong `tests/Feature/ClosedLoopAutopilotTest.php` (33 assertions) xác minh toàn bộ Credit vs USD, Bulk progress, Autopilot Rules, External Link Audit + Link Graph, Claude Analyst Command Center, Aura 1-Click Execute, 1-Click Rollback & Weekly Digest.
- **Frontend TypeScript (`npx tsc --noEmit`):** **PASS (0 lỗi)**.
- **Kiểm thử trình duyệt thực tế (`http://localhost:3000`):** **6/6 trang trọng điểm PASS (0 Console Error, 100% API `200 OK`)**:
  - `/dashboard`: hết Hydration mismatch, thanh `Credit tiêu thụ chu kỳ này` hiện đúng đơn vị `credits`, Sidebar mới 6 mục, Chuông thông báo Popover, `Viết nhanh 1-Click`, và `Trung Tâm Chỉ Huy SEO Thực Tế (GA4 + GSC + Claude Analyst)` + Đề xuất 1-Click của Aura hoạt động chuẩn.
  - `/articles/1`: chuyển đổi `Xem trước` ↔ `Chỉnh sửa & SEO` mượt trong 1 màn hình, đã bỏ nút vòng lặp `Content Studio`.
  - `/internal-links`: thanh `ProductionSectionTabs`, tab mới `External Links` + nút `Quét External Links & Check 404` & `GET /api/v1/internal-links/external` trả `200 OK`.
  - `/rank-tracker`: `<Select>` hiển thị đầy đủ nhãn tiếng Việt thay vì raw value.
  - `/settings/schedules`: khối mới `Autopilot Guardrails & Khung Giờ Đăng Bài` (Manual / Duyệt 1-Click / Full-Auto, khung giờ 08:30 / 14:00 / 20:00, Auto-Ping Index, Auto Refresh, Báo cáo tuần).
  - `/admin` & `/admin/queue`: hết Hydration mismatch ở `AdminLayout`, tab `Hàng đợi tác vụ (Queue)` hoạt động mượt.
