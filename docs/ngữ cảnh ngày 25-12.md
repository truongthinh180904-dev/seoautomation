# BÁO CÁO NGỮ CẢNH & TIẾN ĐỘ (NGÀY 25/12/2026)

> Tiếp nối [ngữ cảnh ngày 22-12](./ngữ%20cảnh%20ngày%2022-12.md). Phiên này tập trung vào chất lượng bước QA của pipeline 4 bước (Outline → Viết bài → SEO Meta + FAQ → QA) sau khi test trực tiếp trên API thật.

## 1. Kết quả test thật (từ khóa "cách tối ưu tốc độ website wordpress chuẩn seo", ~1.400 từ)
- Hybrid routing: Gemini 2.5 Flash (outline, SEO meta + FAQ, QA) + Claude Sonnet 4.6 (viết bài). ~13.6k tokens, ~87s, ~$0.0657 (~1.660đ/bài); Sonnet chiếm >95% chi phí.
- Bài sinh ra: 1.590 từ, 6 H2, 1 bảng, 1 ul, 4 FAQ, không H1 trong body; Sonnet tự đính chính FID → INP.
- QA chấm 90/100 nhưng `passed: false` do 2 nguyên nhân (đã sửa ở mục 2).

## 2. Thay đổi đã thực hiện (backend)
| File | Nội dung |
|---|---|
| `app/Jobs/AI/QAValidationJob.php` | Giữ marker `[H2]`/`[H3]` (và xuống dòng) khi rút text gửi QA, tránh QA "nhìn nhầm" thiếu heading do `strip_tags`. Số đếm `structure` vẫn tính trên HTML gốc. |
| `app/Services/SEO/GoogleSeoPolicyService.php` | (a) Writing policy: bắt buộc dùng `<h3>` cho bước/ý con dưới `<h2>` thay vì `<p><strong>`. (b) QA policy: thêm quy tắc chấm điểm nhất quán (mỗi tiêu chí 10đ, chỉ trừ khi có lỗi cụ thể; dùng `structure` làm nguồn sự thật; không trừ vì chưa có internal link/ảnh; dung sai độ dài ±15%; `passed` = score ≥ 90 và không lỗi nghiêm trọng). |
| `app/Agents/QAValidationAgent.php` | `maxTokens` 1200 → 2000 để JSON báo cáo không bị cắt. |
| `app/Http/Controllers/Api/V1/ArticleController.php` | Tạo Keyword mới dùng đúng cột `search_intent` (trước đó `intent` không nằm trong `$fillable` nên bị bỏ). Log 25/12 16:25 có lỗi `user_id` không có default — code hiện tại đã truyền `user_id`. |

## 3. Sửa 4 test đang fail (không liên quan trực tiếp tới thay đổi QA)
- `app/Services/Chatbot/IntentParserService.php`: `extractTone` chuẩn hóa mọi biến thể bắt đầu bằng "chuyên gia" (vd. "chuyên gia y khoa") về nhãn `chuyên gia`.
- `app/Services/Quality/TrustAndFactVerificationService.php`: regex nhận diện disclaimer YMYL quá lỏng (`lưu ý`, `tham khảo` khớp nhầm heading "Chi phí tham khảo" → không chèn "Lưu ý chuyên môn"). Siết thành: `lưu ý chuyên môn|miễn trừ|tham khảo ý kiến|không thay thế|chuyên gia|bác sĩ|luật sư`.
- `tests/Feature/CreditTest.php`: kỳ vọng giá gpt-4o cập nhật theo `config/ai_costs.php` (2.5 + 10 = 12.5 USD).
- `tests/Feature/MultiIndustryContentEngineTest.php`: đổi docblock `@dataProvider` sang attribute `#[DataProvider]` (PHPUnit mới không còn đọc annotation); đổi tham số hàm sang snake_case khớp khóa provider (named args) rồi ánh xạ lại sang biến camelCase; bổ sung đoạn `<p>` đệm cho dữ liệu mẫu để đạt ngưỡng Content Editor (≥600 từ, ≥4 đoạn). Lưu ý: 6 case dataset này trước đây **chưa từng chạy** (lỗi provider) nên dữ liệu mẫu đã lỗi thời; giờ 7/7 pass trong file này.
- Lưu ý kỹ thuật: khi sửa file có tiếng Việt bằng PowerShell 5.1, `Get-Content`/`Set-Content` không có `-Encoding utf8` sẽ làm hỏng UTF-8/thêm BOM — dùng công cụ edit file thay thế (đã từng phải `git checkout` khôi phục một lần).

## 4. Trạng thái & việc tiếp theo
- Trước khi sửa 4 test: 415/419 pass. Kết quả chạy lại sau sửa: xem mục "Kết quả test" cuối file (cập nhật khi chạy xong).
- Chưa commit; working tree còn các thay đổi cũ ở `OutlineAgent`, `WritingAgent`, `SEOOptimizationAgent`, `AnthropicProvider` (prompt caching), `config/ai.php`, và FE `settings/ai-providers/page.tsx`.
- **Cần làm:** chạy lại bài test thật cùng từ khóa để xác nhận QA ≥ 98/100, `passed: true`, `h3_count > 0`; sau đó commit.
- Lưu ý: log test có `Anthropic API Error: 404 (claude-sonnet-4-6)` trong môi trường `testing` (mock/không có key) — không ảnh hưởng chạy thật nhưng nên kiểm tra tên model nếu gặp 404 trên production.

## 5. Kết quả test
- Trước khi sửa: 415/419 pass.
- `MultiIndustryContentEngineTest` sau sửa: 7/7 pass (178 assertions).
- Chạy lại toàn bộ suite sau sửa cuối: **đang chạy khi lưu ngữ cảnh — chưa có kết quả**; cần chạy lại `php artisan test` ở đầu phiên sau để xác nhận không còn lỗi.
