# BÁO CÁO NGỮ CẢNH & TIẾN ĐỘ (NGÀY 31/12/2026)

> Tiếp nối [ngữ cảnh ngày 28-12](./ngữ%20cảnh%20ngày%2028-12.md) và [kế hoạch nâng cấp chất lượng viết bài 30-12](./ke-hoach-nang-cap-chat-luong-viet-bai-30-12.md). Phiên này tập trung **vá tận gốc các lỗi đa ngành trong pipeline viết bài SEO** (mật độ từ khóa đa từ, độ dài bài, ảnh Stock/Wikimedia lỗi, Internal Link lệch phân khúc, cấu trúc H3, chống lặp khuôn dẫn nguồn), đồng thời **kiểm tra – nâng cấp từng bài từ `#30` đến `#36`** cho website `anninhanthienlong.com` đạt chuẩn Publish Gate 20/20 và LiveSEO 95–97/100.

---

## 1. Các cải tiến cốt lõi trong Pipeline (Đa ngành — tự áp dụng từ bài #37 trở đi)

### 1.1 Chuẩn viết bài, SEO & Kiểm định chất lượng
| File | Nội dung cải tiến |
|---|---|
| `backend/app/Services/SEO/KeywordNormalizer.php` | **Mới:** Chuẩn hóa từ khóa thông minh đa ngành (xử lý biến thể địa danh `TP.HCM` ↔ `TPHCM`, dấu câu, đếm cụm từ khóa chính xác). |
| `backend/app/Services/SEO/SeoScoringEngine.php` | Sửa công thức tính mật độ từ khóa đa từ chuẩn `(count * kwWords) / totalWords * 100`, đồng bộ chấm `schema_markup` từ `quality_report`, áp dụng `KeywordNormalizer` cho H1/H2/Meta/ALT. |
| `backend/app/Services/SEO/GoogleSeoPolicyService.php` | Bắt buộc chia thẻ `<h3>` rõ ràng trong các H2 trọng tâm (chống wall of text); cấm lặp máy móc `"Theo chính sách của..."` quá 2 lần/bài; chuẩn hóa viết hoa địa danh (`TP.HCM`/`TPHCM`) trong SEO Title/Description; yêu cầu kiểm tra nhất quán toán học bảng biểu; buộc dùng tiêu đề mô tả rõ cho nguồn tham khảo (không để tên miền trần). |
| `backend/app/Agents/WritingAgent.php` | Áp mục tiêu độ dài mềm (94% target, trần mềm 102%) để bài tiếng Việt tự rơi gọn trong dải `[0.85x, 1.05x]` không bị vượt trần 2.100 từ. |
| `backend/app/Services/Quality/PublishContentGateService.php` & `ArticleGateAutoRepairService.php` | Siết chặt 20 cổng chặn đăng, bổ sung chỉ dẫn cắt đúng số từ dư khi auto-repair, đồng bộ `ContentCoherenceValidator`, `ArticleFactVerificationService`, `ContentQualityScoringService`, `ArticleQualityReportService`, `SeoMetadataAlignmentService`, `SEOAutoFixService`. |

### 1.2 Ảnh minh họa & Chống ảnh lạc đề / hotlink lỗi
| File | Nội dung cải tiến |
|---|---|
| `backend/app/Services/Article/ArticleMutationService.php` | Chặn tuyệt đối chèn `MediaAsset` trạng thái `failed` / hotlink ngoài vào HTML; tự làm sạch `figcaption` (bỏ `"Ảnh minh họa —"`, `"(Unsplash)"`, `"(Pexels)"`, giữ dấu ngoặc địa danh hợp lệ); bổ sung `width`/`height` và tự gắn từ khóa chính vào ALT ảnh đầu tiên. |
| `backend/app/Services/Media/StockImageSearchService.php` | Chỉ gọi Wikimedia khi các kho stock chính trả 0 ảnh; mở rộng bộ lọc chặn ảnh tư liệu quân sự/di tích, đền chùa (`shrine/temple/meiji`), sách luật nước ngoài (`gesetz/vermanlg`), showroom ô tô (`car dealership/car keys`), sảnh khách sạn (`hotel lobby`), slide thuyết trình (`sales value/sales chart`). |
| `backend/app/Services/Media/GeminiImageGenerationService.php` | Cải thiện đồng bộ kế hoạch ảnh 3 kho (Brand / Stock / AI). |

### 1.3 Internal Linking thông minh theo phân khúc & không rập khuôn
| File | Nội dung cải tiến |
|---|---|
| `backend/app/Services/SEO/WebsiteInternalLinkDiscoveryService.php` | **Mới:** Tự động khám phá trang nội bộ HTTP 200 sống trên website không phụ thuộc CMS. |
| `backend/app/Services/SEO/SafeInternalLinkInjectorService.php` | **Mới:** Chèn Internal Link HTTP 200 an toàn vào đoạn `<p>` thân bài, đồng bộ `articles.internal_links`, xoay nhiều mẫu câu ngữ cảnh tự nhiên theo loại trang (`/profile`, `/about`, `/contact`, dịch vụ) thay vì lặp 1 câu cứng. |
| `backend/app/Services/Memory/WorkspaceKnowledgeMemoryService.php` | Chặn gán nhầm URL dịch vụ chuyên biệt (ví dụ `/services/industrial`) vào bài thuộc phân khúc khác (chung cư, sự kiện, tòa nhà văn phòng...). |

### 1.4 Giao diện hiển thị & Kiểm thử
| File | Nội dung cải tiến |
|---|---|
| `frontend/components/features/articles/ArticlePreview.tsx` | Chuẩn hóa hiển thị ảnh `<figure>` căn giữa, bo góc, giới hạn chiều cao `max-h-[520px]`; sửa thanh tiến độ điểm QA hiển thị đúng tỷ lệ `40/40`, `30/30`, `15/15`, `15/15` thay vì lấy điểm thô làm `%`. |
| `backend/tests/Unit/MultiIndustryQualityArchitectureTest.php` | **Mới:** Bộ unit test kiểm chứng kiến trúc đa ngành (chuẩn hóa từ khóa, mật độ đa từ, lọc ảnh, internal link). |
| `backend/tests/Feature/ArticleQualityAndMediaHardeningTest.php` & `EndToEndPhase2WorkflowTest.php` | Cập nhật 2 test fixture khớp hành vi mới (làm sạch `(Unsplash)` trong caption và công thức mật độ từ khóa đa từ chuẩn). |

---

## 2. Kết quả rà soát & nâng cấp từng bài `#30 → #36` (`anninhanthienlong.com`)

Phát hiện thực tế sau khi rà từng bài: `#30` và `#31` đạt chuẩn tốt, nhưng `#32 → #36` bị tụt chất lượng ở cấu trúc H3, lỗi toán bảng giá (`#32`), vượt trần từ & hotlink Wikimedia (`#33`, `#34`), ảnh stock lạc đề (đền Meiji Nhật, sách luật Đức, showroom ô tô, sảnh khách sạn, lịch chó, slide Sales), gán nhầm link `/services/industrial`, và tụt LiveSEO (`#34` 83đ, `#36` 81đ).

Đã sửa và xác minh lại từng bài `#32 → #36` kèm ảnh local WebP chuẩn bối cảnh Việt Nam (<100KB) và JSON-LD Schema:

| Bài | Từ khóa chính | Số từ | H2 / H3 | QR | LiveSEO | Publish Gate | Coherence | Ảnh & Trình duyệt |
|---|---|---:|---:|---:|---:|---|---|---|
| **#30** | cách chọn công ty bảo vệ uy tín tại tphcm | 2.942 | 6 / 12 | 100/100 | 94/100 | PASS | PASS | 5/5 local WebP HTTP 200 |
| **#31** | quy trình xử lý sự cố an ninh tại tòa nhà văn phòng | 2.112 | 6 / 14 | 100/100 | 85/100 | PASS | PASS | 3/3 local WebP HTTP 200 |
| **#32** | bảng giá thuê bảo vệ chung cư tại tphcm *(đã sửa bảng 1 vị trí = 2 nhân sự)* | 2.060 | 8 / 13 | **100/100** | **97/100** | **PASS** | **PASS** | 4/4 WebP HTTP 200, Chrome OK |
| **#33** | dịch vụ bảo vệ nhà máy khu công nghiệp tphcm *(bỏ 2 Wikimedia + sảnh KS)* | 2.029 | 7 / 13 | **100/100** | **97/100** | **PASS** | **PASS** | 4/4 WebP HTTP 200, Chrome OK |
| **#34** | thuê bảo vệ sự kiện tại tphcm cần lưu ý gì *(tăng từ 83 → 95)* | 1.972 | 6 / 12 | **100/100** | **95/100** | **PASS** | **PASS** | 4/4 WebP HTTP 200, Chrome OK |
| **#35** | giải pháp camera giám sát kết hợp bảo vệ cho kho bãi *(bỏ link cảng dăm gỗ)* | 1.998 | 7 / 12 | **100/100** | **97/100** | **PASS** | **PASS** | 4/4 WebP HTTP 200, Chrome OK |
| **#36** | kinh nghiệm thuê bảo vệ tòa nhà văn phòng tại tphcm *(tăng từ 81 → 97)* | 2.045 | 6 / 12 | **100/100** | **97/100** | **PASS** | **PASS** | 4/4 WebP HTTP 200, Chrome OK |

---

## 3. Kết quả kiểm thử (31/12/2026)
- **Backend Unit Suite:** **15/15 PASS** (45 assertions).
- **7 bộ test trọng tâm SEO / Quality / Media / Linking / Publish Gate:** **71/71 PASS** (544 assertions, 5.5s).
- **Frontend:** `npx tsc --noEmit` (**0 lỗi**), `eslint` trên `ArticlePreview.tsx` (**0 lỗi**).
- **Headless Chrome + HTTP thực tế:** 5/5 bài `#32 → #36` render đầy đủ H1, 4/4 ảnh WebP HTTP 200, thanh điểm QA `40/40`, `30/30`, `15/15`, đủ `schema_markup` và `review_token`.

---

## 4. Tồn đọng & Việc ưu tiên cho phiên sau
1. **Khóa cứng 3 quy tắc mới thành Gate + AutoRepair bằng code** (hiện mới nhắc bằng prompt):
   - `min_content_h3`: bắt buộc đủ H3 nội dung cho bài >= 1.500 từ.
   - `no_repetitive_brand_boilerplate`: chặn lặp cụm `"Theo chính sách của..."` >= 4 lần/bài.
   - `descriptive_reference_anchors`: chặn anchor tên miền trần trong `<h2>Nguồn tham khảo</h2>`.
2. **Nâng độ chính xác ảnh tự động:** Thêm bước Vision check (hoặc ưu tiên kho Brand/AI hơn Stock khi độ khớp ngữ nghĩa thấp) và đăng ký ảnh AI mới vào `ai_media_library` để tái sử dụng tự động.
3. **Chạy nghiệm thu one-shot bài #37** (và thử thêm 1 ngành khác) bằng pipeline thật không chỉnh tay để đo chất lượng sau khi khóa Gate.
4. **Dọn 3 lỗi test có sẵn từ trước (ngoài phạm vi SEO):**
   - `ActionApprovalController::reject()` truyền named param `actor:` không khớp `ActionApprovalService::rejectAction(... $actorOrReason)` (làm fail 3 test chatbot).
   - `PublishingSafetyAndYmylGuardTest` cần fake `GenerateArticleJob` dưới `QUEUE_CONNECTION=sync`.
   - `InChatContentInteractionTest` cần `Http::fake()` để không gọi mạng thật khi chạy test.
