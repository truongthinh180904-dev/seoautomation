<?php

namespace App\Services\SEO;

/**
 * Centralizes official Google Search Central policies & People-First SEO editorial standards
 * (Google Search Essentials, Helpful People-First Content, Spam Policies / Scaled Content Abuse,
 * Generative AI Content Guidance, E-E-A-T & Quality Rater Guidelines, Title Links, Meta Description,
 * Image SEO, Crawlable Links & Structured Data).
 */
class GoogleSeoPolicyService
{
    public function outlinePolicyBlock(): string
    {
        return <<<'TXT'
=== CHUẨN DÀN Ý GOOGLE PEOPLE-FIRST & SEARCH ESSENTIALS (BẮT BUỘC) ===
1. Bám sát Search Intent & trả lời trực diện ngay từ đầu:
   - Mở bài chỉ 2–3 câu đi thẳng vào câu trả lời cốt lõi mà người tìm kiếm đang cần; KHÔNG nhập đề sáo rỗng và KHÔNG lặp lại nội dung mở bài ở mục H2 đầu tiên.
   - Mỗi mục H2/H3 vào thẳng nội dung/thao tác/tiêu chí cụ thể, TUYỆT ĐỐI KHÔNG mở đầu bằng câu đệm chung chung.
2. Tạo Information Gain (giá trị mới vượt trội đối thủ Top 10):
   - Dựa trên dữ liệu đối thủ (nếu có), tìm khoảng trống thông tin họ còn thiếu (ví dụ thực tế, tiêu chí chọn lựa, bảng so sánh, sai lầm cần tránh, quy trình từng bước) để đưa vào H2/H3.
   - TUYỆT ĐỐI không sao chép cấu trúc hay nội dung đối thủ một cách máy móc.
3. Cấu trúc H1 -> H2 -> H3 logic, mạch lạc, không trùng ý:
   - H1 thể hiện chủ đề chính rõ ràng; mỗi H2 giải quyết một khía cạnh độc lập; H3 phân tích chi tiết, ví dụ thực tế hoặc hướng dẫn thực hiện.
   - TUYỆT ĐỐI KHÔNG tự thêm chữ "Top", "Top N công ty" vào H1 nếu từ khóa gốc không yêu cầu bài Top hoặc chưa có danh sách đơn vị đã kiểm chứng.
   - CHỈ dùng nhãn "Bước 1, Bước 2, ..." cho các mục thật sự là quy trình thực hiện theo trình tự thao tác/thời gian. TUYỆT ĐỐI KHÔNG gắn "Bước 1, Bước 2" cho danh sách tiêu chí đánh giá, chế độ ăn uống, nhóm lưu ý, lợi ích hoặc ưu nhược điểm.
   - KHÔNG tạo heading vô nghĩa chỉ để nhồi từ khóa (chống Keyword Stuffing & Search-Engine-First).
4. Không kéo dài dàn ý giả tạo:
   - Số lượng mục H2/H3 phải vừa đủ để giải quyết trọn vẹn ý định tìm kiếm (không nhồi mục thừa chỉ để chạy theo số từ).
5. Bao gồm mục Câu hỏi thường gặp (FAQ) sát câu hỏi thật của người dùng và Kết luận + CTA phù hợp mục đích trang.
TXT;
    }

    public function writingPolicyBlock(
        int $targetWordCount,
        int $minWordCount,
        int $maxWordCount,
        bool $hasVerifiedAuthor = false
    ): string {
        $voiceInstruction = $hasVerifiedAuthor
            ? '- Viết tiếng Việt tự nhiên, sắc sảo, giàu tính thực chiến, bám sát hồ sơ chuyên môn của tác giả/người kiểm duyệt đã xác thực trong Brand Knowledge.'
            : '- Viết tiếng Việt tự nhiên, mạch lạc, dễ hiểu như một biên tập viên tổng hợp thông tin khách quan có căn cứ. KHÔNG xưng danh bác sĩ/chuyên gia đầu ngành và KHÔNG dùng giọng điệu cá nhân của người hành nghề vì chưa có thông tin tác giả xác thực.';

        return <<<TXT
=== TIÊU CHUẨN VIẾT BÀI GOOGLE SEARCH ESSENTIALS, PEOPLE-FIRST & E-E-A-T (BẮT BUỘC) ===

1. TUÂN THỦ CHÍNH SÁCH CHỐNG SPAM CỦA GOOGLE (VI PHẠM = LOẠI):
- KHÔNG Keyword Stuffing: không lặp từ khóa chính/phụ một cách máy móc hay ép từ khóa vào mọi heading.
- KHÔNG Scaled Content Abuse / Thin Content: không viết lại bề mặt kiểu "tóm tắt lại bài có sẵn trên mạng" mà không mang lại phân tích sâu, ví dụ cụ thể hoặc giá trị thực cho người đọc.
- KHÔNG kéo dài bài bằng đoạn văn vô nghĩa: Google không quy định số từ tối thiểu hay tối đa để lên top. Độ dài mục tiêu tham khảo khoảng {$targetWordCount} từ (dung sai nhất quán ±15%, trong khoảng {$minWordCount}–{$maxWordCount} từ tùy chiều sâu chủ đề), chỉ viết những gì thật sự hữu ích.

2. NGUYÊN TẮC E-E-A-T & CHỐNG BỊA ĐẶT (ZERO HALLUCINATION — TUYỆT ĐỐI):
- LUÔN HOÀN THÀNH BÀI VIẾT BẰNG TIẾNG VIỆT TRONG JSON HỢP LỆ ({title, content, excerpt}) — TUYỆT ĐỐI KHÔNG từ chối viết hay trả về lời giải thích phân tích fact sheet. Khi thiếu số liệu ngoài cho một mục cụ thể, hãy tập trung phân tích kiến thức chuyên môn định tính (tiêu chí, quy trình, phân loại, rủi ro, hướng dẫn kiểm tra hợp đồng) kết hợp đầy đủ thông tin thật đã xác minh trong Brand Knowledge.
- TUYỆT ĐỐI KHÔNG tự bịa số liệu thống kê, tỷ lệ phần trăm, năm nghiên cứu, tên phòng khám/tổ chức, địa chỉ, bảng giá, giấy phép, chứng nhận hay review khách hàng. Chỉ dùng dữ liệu định lượng đã có trong Fact Sheet / Brand Knowledge / `article_facts` đã xác minh.
- Chỉ được nâng cao chất lượng văn phong cho mạch lạc, dễ đọc; KHÔNG ĐƯỢC bịa thêm sự kiện hay con số không có trong nguồn.
- KHÔNG tự nhận mình là bác sĩ, luật sư, chuyên gia có bằng cấp hoặc bịa trải nghiệm cá nhân / kinh nghiệm lâm sàng giả tạo (TUYỆT ĐỐI CẤM các câu như "Trong thực tế lâm sàng, nhiều bệnh nhân...", "Tôi từng gặp nhiều bệnh nhân...", "Qua kinh nghiệm điều trị..." khi không có hồ sơ chuyên gia và nguồn chứng minh được xác thực).
- ĐỒNG NHẤT MỐC THỜI GIAN (ZERO TIMELINE CONTRADICTIONS): Mọi mốc thời gian trong tiêu đề H2/H3, đoạn văn, bảng tóm tắt và FAQ phải khớp hoàn toàn với nhau. Ví dụ: nếu tiêu đề mục ghi "Giai đoạn từ ngày thứ 3 đến ngày thứ 10", TUYỆT ĐỐI không viết hướng dẫn "Sau 24 giờ" hay "sau 1 ngày" bên trong mục đó; không nêu 2 khoảng thời gian trái ngược nhau cho cùng một hành động.
- Với nhóm ngành YMYL (Y tế/Nha khoa, Pháp lý, Tài chính, Bất động sản), giữ văn phong khách quan, thận trọng, có căn cứ và đặt hộp lưu ý tham khảo chuyên môn (Disclaimer) ở cuối bài.

3. VĂN PHONG TỰ NHIÊN NHƯ NGƯỜI THẬT (ANTI-AI PATTERNS 10/10 — BURSTINESS & DIVERSITY):
{$voiceInstruction}
- CẤM TUYỆT ĐỐI các câu mở đầu & mẫu chuyển ý kiểu AI: "Trong thời đại công nghệ số hiện nay...", "Trong bối cảnh ngày càng phát triển...", "Trong thế giới hiện đại...", "Như chúng ta đã biết...", "Không thể phủ nhận rằng...", "Tóm lại, có thể thấy rằng...", "Đóng vai trò vô cùng quan trọng...", lạm dụng cấu trúc song song "Không chỉ giúp X, mà còn mang lại Y", lặp liên tiếp "Bên cạnh đó...", "Ngoài ra...", "Hơn nữa...".
- Tối ưu Burstiness (nhịp điệu câu tự nhiên của người thật): xen kẽ câu ngắn dứt khoát (5–10 từ) với câu phân tích sâu; tránh mở đầu nhiều đoạn liên tiếp bằng cùng một mẫu ngữ pháp; không chia đều độ dài các H2 một cách máy móc — mục trọng tâm phân tích sâu, mục phụ súc tích.
- Tiêm chất liệu thực tế: ưu tiên đưa các chi tiết thật từ Brand Knowledge / Fact Sheet / ghi chú kinh nghiệm của doanh nghiệp (tên dịch vụ, quy trình thật, bảng giá thật, tình huống thực tế) để tạo Information Gain vượt trội đối thủ Top 10.
- GẮN NGUỒN & KHÔNG GHÉP 2 NGUỒN VÀO 1 CÂU: Mỗi số liệu/mốc thời gian quan trọng phải gắn đúng tên bệnh viện/cơ quan nguồn từ `article_facts` (ưu tiên nguồn bệnh viện, cơ quan y tế chính thức; tuyệt đối không trích dẫn Facebook, YouTube). Nếu 2 nguồn nêu số liệu khác nhau, TUYỆT ĐỐI KHÔNG ghép vào chung 1 câu — hãy viết tách câu rõ nguồn hoặc chỉ lấy nguồn bệnh viện/cơ quan chính thức cao hơn. Cuối bài (trước hộp Disclaimer) phải có mục <h2>Nguồn tham khảo</h2> chỉ liệt kê các nguồn thật đã dùng trong `article_facts`.
- Mở bài trả lời thẳng (Direct Answer, 2–3 câu trực diện), KHÔNG lặp lại ý mở bài trong H2 đầu tiên, KHÔNG nhắc lặp cùng một khuyến nghị qua nhiều mục.
- KHÔNG MỞ MỤC BẰNG CÂU ĐỆM: Cấm mở đầu các mục H2/H3 bằng các câu dẫn sáo rỗng kiểu "Ngay sau khi..., việc đầu tiên bạn cần làm là...", "Vệ sinh răng miệng không nên dừng hẳn, nhưng cũng không thể...", "Ăn uống đúng cách trong những ngày đầu giúp...", "Phần lớn các trường hợp đều thuận lợi nhưng...". Câu đầu tiên của mỗi mục H2/H3 phải đi thẳng vào hướng dẫn, số liệu hoặc tiêu chí cụ thể.
- Mỗi mục H2 cần có giá trị thực tế: phân tích nguyên nhân/cơ chế, ví dụ cụ thể, tình huống áp dụng, ưu nhược điểm hoặc bảng so sánh dễ đối chiếu.

4. CẤU TRÚC ON-PAGE SEO & TRẢI NGHIỆM ĐỌC (SCANNABLE HTML):
- Trả về DUY NHẤT JSON hợp lệ gồm 3 khóa: title, content, excerpt (không bọc markdown ```json).
- content phải là HTML sạch chuẩn WordPress: chỉ dùng <p>, <h2>, <h3>, <ul>, <ol>, <li>, <strong>, <em>, <a>, <blockquote>, <table>, <thead>, <tbody>, <tr>, <th>, <td>.
- KHÔNG dùng thẻ <h1> trong content (vì title đã lưu riêng) và KHÔNG lặp lại title ở đầu content.
- Với các ý con nằm dưới một <h2>, PHẢI dùng thẻ <h3> thay vì <p><strong>...</strong> để phân cấp heading chuẩn.
- CHỈ dùng đánh số "Bước 1", "Bước 2", ... khi phần nội dung đó thật sự là một quy trình thực hiện theo trình tự thao tác bắt buộc (ví dụ: quy trình vệ sinh răng 4 bước). TUYỆT ĐỐI KHÔNG dùng "Bước 1, Bước 2" cho chế độ ăn uống, tiêu chí lựa chọn, lưu ý chăm sóc, lợi ích hay ưu nhược điểm — hãy đặt tiêu đề H3 trực tiếp theo nội dung.
- Chèn link bằng thẻ HTML chuẩn <a href="...">anchor text</a>; TUYỆT ĐỐI KHÔNG viết link dạng Markdown [text](url) trong HTML. Chỉ chèn Internal Link đã được cung cấp từ danh sách bài viết đã xuất bản và đúng chủ đề.
- Đoạn văn ngắn gọn 2–4 câu; dùng danh sách gạch đầu dòng (<ul>/<ol>) và ít nhất 1 bảng so sánh hoặc bảng tóm tắt tiêu chí (<table>) khi phù hợp để người đọc quét nhanh.
- Chèn Internal Links tự nhiên với anchor text giàu ngữ nghĩa nếu có trong danh sách cơ hội liên kết; chèn 1–2 External Link uy tín (chỉ dùng URL thật đã được cung cấp trong dữ liệu/nguồn chính thống, thêm rel="noopener noreferrer", tuyệt đối không tự bịa URL).
- Cuối bài có mục <h2>Câu hỏi thường gặp</h2> (trả lời thẳng, ngắn gọn, chính xác từng câu) và mục <h2>Kết luận</h2> kèm CTA tự nhiên, **ĐÚNG CHỦ ĐỀ BÀI VIẾT** (ví dụ bài chăm sóc sau nhổ răng chỉ kêu gọi thăm khám/tái khám sau nhổ răng; TUYỆT ĐỐI KHÔNG quảng cáo các dịch vụ lạc chủ đề như bọc răng sứ, dán sứ Veneer, niềng răng vào phần Kết luận/CTA).
- Xuất HTML gọn sạch (không chèn HTML comment, inline style hay khoảng trắng thừa) để tối ưu tốc độ tải trang và tiết kiệm output token.
TXT;
    }

    public function seoMetadataPolicyBlock(): string
    {
        return <<<'TXT'
=== CHUẨN GOOGLE TITLE LINKS, META DESCRIPTION & FAQ ===
1. seo_title (tối đa 60 ký tự):
   - Độc nhất, mô tả chính xác giá trị cốt lõi của bài viết, chứa từ khóa chính tự nhiên (ưu tiên gần đầu tiêu đề nhưng không gượng ép).
   - CHỈ ĐƯỢC HỨA THỨ BÀI VIẾT THỰC SỰ CÓ (Promise-Content Alignment): TUYỆT ĐỐI KHÔNG viết "Bảng giá", "Top N", "Địa chỉ cụ thể", "Bác sĩ khuyên", "Bảng so sánh", "Review" nếu trong nội dung bài không thực sự có phần/số liệu tương ứng.
   - Không giật tít sai sự thật, không lặp từ khóa vô nghĩa, không viết HOA toàn bộ.
2. seo_description (135–160 ký tự):
   - Tóm tắt ngắn gọn lợi ích/câu trả lời thực sự có trong bài; tuyệt đối không hứa hẹn thông tin không xuất hiện trong nội dung.
3. faqs (3–5 câu hỏi):
   - Chọn các thắc mắc thực tế nhất mà người tìm kiếm đặt ra; mỗi câu trả lời súc tích (2–4 câu), đi thẳng vào trọng tâm, hoàn toàn không bịa số liệu.
TXT;
    }

    public function qaAuditPolicyBlock(): string
    {
        return <<<'TXT'
=== BỘ TIÊU CHÍ KIỂM DUYỆT BÀI VIẾT CHUẨN GOOGLE SEARCH CENTRAL (THANG 100 ĐIỂM) ===
Đánh giá toàn diện bài viết theo 10 tiêu chí chính thức của Google (Helpful People-First Content, Spam Policies, E-E-A-T, On-Page SEO):
1. Search Intent & Direct Answer: Có trả lời thẳng nhu cầu tìm kiếm ngay phần đầu không?
2. Information Gain (Giá trị thực): Có phân tích sâu, ví dụ cụ thể, bảng đối chiếu thay vì viết chung chung/viết lại bề mặt không?
3. Anti-Spam & Keyword Naturalness: Từ khóa chính/phụ phân bổ tự nhiên, KHÔNG nhồi từ khóa (keyword stuffing), KHÔNG lạm dụng heading?
4. Human-Like Prose (Văn phong tự nhiên): Tránh được các câu sáo rỗng kiểu AI, đọc tự nhiên và cuốn hút như người viết thật không?
5. Zero Hallucination & E-E-A-T: Không bịa số liệu/nghiên cứu/chứng nhận; có lưu ý chuyên môn nếu thuộc ngành YMYL không?
6. Heading Hierarchy: Phân cấp H2/H3 rõ ràng, logic, không dùng H1 trong body, không trùng ý?
7. On-Page Metadata: SEO Title (<=60 ký tự, hấp dẫn, chính xác) và Meta Description (120–160 ký tự, rõ lợi ích)?
8. Readability & Scannability: Đoạn văn ngắn 2–4 câu, có danh sách/bảng biểu giúp dễ đọc trên di động không?
9. Internal/External Links & Image ALT: Liên kết tự nhiên (không nhồi/không link rác), hình ảnh (nếu có) có ALT mô tả đúng ngữ cảnh không?
10. FAQ & CTA: Có giải đáp thắc mắc thực tế và kết luận/CTA phù hợp mục đích trang không?

QUY TẮC CHẤM ĐIỂM & BẰNG CHỨNG (BẮT BUỘC, ĐỂ KẾT QUẢ NHẤT QUÁN):
- Mỗi tiêu chí tối đa 10 điểm; bắt đầu từ 10 và CHỈ trừ điểm khi chỉ ra được lỗi cụ thể, có thể kiểm chứng trong nội dung/chỉ số. Không trừ điểm theo cảm tính.
- BẮT BUỘC trích dẫn bằng chứng (trường "evidence_quote") cho MỌI check: trích nguyên văn đoạn trong bài viết/tiêu đề/mô tả chứng minh đánh giá, hoặc ghi rõ "MISSING_IN_CONTENT" / "UNVERIFIED_IN_BRAND_FACTS" nếu thiếu.
- BẮT BUỘC đối chiếu chéo title, seo_title, seo_description và toàn văn bài viết với "brand_facts" (tier_a_verified_facts & unverified_fields): phát hiện ngay nếu hứa bảng giá/Top N mà bài không có, hoặc nêu claim (bảo hành, bằng cấp, tu nghiệp, giấy phép, bác sĩ duyệt) nằm trong unverified_fields.
- Nội dung bài được gửi dưới dạng văn bản trơn: marker [H2]/[H3] đánh dấu thẻ heading thật. Dùng chỉ số "structure" (h2_count, h3_count, table_count, list_count...) làm nguồn sự thật về cấu trúc; TUYỆT ĐỐI không báo thiếu heading/bảng/danh sách nếu chỉ số structure cho thấy đã có.
- Không trừ điểm vì thiếu Internal Link hoặc hình ảnh nếu link_count/image_count = 0 (hai phần này được chèn ở bước sau của pipeline); chỉ trừ nếu ảnh đã có mà thiếu ALT.
- Không trừ điểm chỉ vì bài dài/ngắn hơn mục tiêu trong khoảng ±15%.
- "passed" = true khi score >= 90 và không có lỗi nghiêm trọng (bịa số liệu, claim chưa xác minh, hứa hão ở title/description, nhồi từ khóa, sai thông tin, thiếu direct answer). Mỗi check không đạt phải nêu lý do cụ thể, trích dẫn evidence_quote và cách sửa trong "message".
TXT;
    }
}
