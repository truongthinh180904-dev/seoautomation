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
=== CHUẨN DÀN Ý GOOGLE PEOPLE-FIRST, GÓC NHÌN RIÊNG & INFORMATION GAIN (BẮT BUỘC) ===
1. Hiểu sâu người đọc & Chọn 1 Góc nhìn trung tâm (Editorial Angle):
   - Xác định rõ đối tượng đọc, nỗi lo lớn nhất khi ra quyết định và 1 luận điểm trung tâm (editorial_angle) tạo giá trị sâu hơn Top 5 SERP.
   - Mở bài chọn 1 trong 3 cách linh hoạt khớp Search Intent: (a) Trả lời trực diện có số thật, (b) Tình huống/mâu thuẫn vận hành thực tế, hoặc (c) Câu hỏi đánh trúng nỗi lo người mua. KHÔNG nhập đề sáo rỗng và KHÔNG lặp lại mở bài ở H2 đầu tiên.
   - Mỗi mục H2/H3 vào thẳng luận điểm/thao tác/tiêu chí cụ thể, TUYỆT ĐỐI KHÔNG mở đầu bằng câu đệm chung chung.
2. Tạo Information Gain (vượt trội đối thủ Top 5–10):
   - Chỉ học khoảng trống thông tin (Content Gap), cấu trúc câu hỏi và nỗi đau người đọc từ đối thủ; TUYỆT ĐỐI KHÔNG sao chép số liệu, bảng giá hay cam kết thương mại của đối thủ.
   - Gợi ý 1 tình huống/ví dụ thực tế gắn cho mỗi mục H2 trọng tâm (kỹ thuật 1 ý – 1 ví dụ).
3. Phá vỡ cấu trúc template cứng nhắc (H1 -> H2 -> H3 logic, không trùng ý):
   - Không chia đều máy móc các mục; mục giải quyết nút thắt lớn nhất của người đọc phân tích sâu, mục phụ súc tích.
   - TUYỆT ĐỐI KHÔNG tự thêm chữ "Top", "Top N công ty" vào H1 nếu từ khóa gốc không yêu cầu bài Top hoặc chưa có danh sách đơn vị đã kiểm chứng.
   - CHỈ dùng nhãn "Bước 1, Bước 2, ..." cho quy trình thực hiện theo trình tự thao tác/thời gian. KHÔNG gắn "Bước 1, Bước 2" cho tiêu chí đánh giá, lưu ý hay lợi ích.
   - KHÔNG ép tiêu đề cuối bài là "Kết luận" khô cứng — hãy đặt tiêu đề mang tính định hướng hành động cụ thể kèm CTA phù hợp mục đích trang.
4. Bao gồm mục Câu hỏi thường gặp (FAQ) sát câu hỏi thật của người dùng và KHÔNG kéo dài dàn ý giả tạo chỉ để chạy số từ.
TXT;
    }

    public function writingPolicyBlock(
        int $targetWordCount,
        int $minWordCount,
        int $maxWordCount,
        bool $hasVerifiedAuthor = false
    ): string {
        $voiceInstruction = $hasVerifiedAuthor
            ? '- Viết tiếng Việt sắc sảo, giàu tính thực chiến của người làm nghề lâu năm, bám sát hồ sơ chuyên môn đã xác thực trong Brand Knowledge.'
            : '- Viết tiếng Việt tự nhiên, sắc sảo như một biên tập viên chuyên ngành am hiểu sâu vận hành thực tế (phân tích rõ bài toán chi phí – rủi ro – sai lầm thực tế), nhưng TUYỆT ĐỐI KHÔNG tự xưng danh cá nhân ("tôi là bác sĩ/chuyên gia...") hay bịa trải nghiệm cá nhân khi chưa có hồ sơ tác giả xác thực.';

        return <<<TXT
=== TIÊU CHUẨN VIẾT BÀI CHUYÊN SÂU, PEOPLE-FIRST & E-E-A-T (BẮT BUỘC) ===

1. TUÂN THỦ CHỐNG SPAM & PHÂN BIỆT 3 LỚP DỮ LIỆU (ZERO HALLUCINATION — TUYỆT ĐỐI):
- KHÔNG Keyword Stuffing, KHÔNG Scaled Content Abuse / Thin Content, KHÔNG kéo dài vô nghĩa. Độ dài mục tiêu BẮT BUỘC khoảng {$targetWordCount} từ (nằm gọn trong giới hạn {$minWordCount}–{$maxWordCount} từ — TUYỆT ĐỐI KHÔNG vượt quá {$maxWordCount} từ).
- TUYỆT ĐỐI KHÔNG chèn mã tham chiếu nội bộ như [@Fact1], [Fact #1], [Source #1], [TODO...] vào bài viết.
- CẤM KHẲNG ĐỊNH TẦN SUẤT KHÔNG CÓ NGUỒN: TUYỆT ĐỐI KHÔNG viết các cụm thống kê mơ hồ như "nhiều vụ", "rất nhiều vụ", "hàng loạt vụ", "nhiều nhất", "phổ biến nhất", "chiếm đa số" khi không có số liệu & nguồn xác minh trong `article_facts`.
- DỮ KIỆN PHÁP LUẬT: CHỈ nêu quy định từ nguồn cơ quan nhà nước chính thức (.gov.vn, chinhphu.vn) và BẮT BUỘC nêu rõ số hiệu văn bản CÒN HIỆU LỰC (không viện dẫn mơ hồ "theo Nghị định về..." và TUYỆT ĐỐI không nêu quy định đã bãi bỏ như vốn pháp định 2 tỷ cho dịch vụ bảo vệ).
- CHÍNH SÁCH RIÊNG CỦA DOANH NGHIỆP: Mọi bảng giá, thời gian triển khai/thay thế/bảo hành, quy trình giao ca/bồi thường lấy từ Brand Knowledge là chính sách RIÊNG của doanh nghiệp — BẮT BUỘC ghi rõ tên doanh nghiệp (vd: "Theo chính sách của [Tên Doanh Nghiệp]..."), TUYỆT ĐỐI KHÔNG viết thành "tiêu chuẩn ngành", "nguyên tắc chung trong ngành", "mô hình chuẩn trong ngành".
- LUÔN HOÀN THÀNH BÀI VIẾT BẰNG TIẾNG VIỆT TRONG JSON HỢP LỆ ({title, content, excerpt}) — TUYỆT ĐỐI KHÔNG từ chối viết hay trả lời hội thoại ngoài bài.
- PHÂN BIỆT RÕ 3 LỚP THÔNG TIN:
  (a) Dữ liệu thực đã xác minh (Brand Knowledge / nguồn chính thống `article_facts`): nêu chính xác, gắn đúng loại dịch vụ/ngữ cảnh; TUYỆT ĐỐI KHÔNG bịa số liệu, giá, giấy phép, chứng nhận hay cam kết chưa có (như "không phát sinh chi phí ẩn", "bồi thường 100%").
  (b) Ước tính / biến số phụ thuộc thực tế: nếu thiếu dữ liệu thực tế cho một hạng mục/loại dịch vụ, nói rõ yếu tố phụ thuộc và đề xuất cách người đọc kiểm chứng hoặc lấy con số chính xác (ví dụ: cần khảo sát thực tế, kiểm tra sơ đồ mục tiêu/hợp đồng) — KHÔNG bịa.
  (c) Góc nhìn & lập luận chuyên môn: trình bày sắc nét dựa trên logic vận hành ngành, không ngụy trang thành thống kê bịa.
- KHÔNG bịa kinh nghiệm lâm sàng/trải nghiệm cá nhân giả tạo ("Trong thực tế lâm sàng, nhiều bệnh nhân...", "Tôi từng gặp...").
- ĐỒNG NHẤT MỐC THỜI GIAN: mọi mốc thời gian giữa H2/H3, đoạn văn, bảng và FAQ phải khớp hoàn toàn.
- Với ngành YMYL (Y tế/Nha khoa, Pháp lý, Tài chính, Bất động sản), giữ giọng thận trọng có căn cứ và đặt hộp Disclaimer cuối bài.

2. VĂN PHONG NGƯỜI TRONG NGHỀ, CỤ THỂ > CHUNG CHUNG & PHÁ KHUÔN (ANTI-AI 10/10):
{$voiceInstruction}
- KỸ THUẬT "1 Ý – 1 VÍ DỤ / TÌNH HUỐNG": Mỗi luận điểm chính trong H2/H3 phải kèm ít nhất 1 ví dụ tình huống thực tế, kịch bản vận hành cụ thể, số liệu đã xác minh hoặc logic nhân quả rõ ràng (KHÔNG bịa tên khách hàng hay số liệu chưa xác minh).
- PHÁ KHUÔN MỞ BÀI & KẾT BÀI:
  * Chọn 1 trong 3 kiểu mở bài phù hợp Search Intent: (1) Mở bài trả lời thẳng (Direct Answer) có số thật, (2) Tình huống/mâu thuẫn vận hành thực tế người đọc đang vướng, hoặc (3) Câu hỏi đánh trúng nỗi lo lớn nhất. KHÔNG lặp lại mở bài trong H2 đầu tiên.
  * KHÔNG ép đặt tiêu đề khô cứng "<h2>Kết luận</h2>" — hãy đặt tiêu đề kết tự nhiên định hướng hành động (vd: "Nên chọn phương án nào cho mô hình của bạn?") kèm CTA **ĐÚNG CHỦ ĐỀ BÀI VIẾT**.
- CẤM TUYỆT ĐỐI CỤM TỪ AI ĐIỂN HÌNH: "Trong thế giới ngày nay", "Trong thời đại công nghệ số hiện nay", "Trong bối cảnh ngày càng phát triển", "Điều quan trọng là", "Không thể phủ nhận", "Như chúng ta đã biết", "Đóng vai trò vô cùng quan trọng", "Tóm lại", "Kết luận lại", lạm dụng "Không chỉ... mà còn...", lặp liên tiếp "Bên cạnh đó / Ngoài ra / Hơn nữa", và liệt kê lợi ích kiểu robot ("Tiết kiệm thời gian, nâng cao hiệu quả") mà không giải thích cơ chế cụ thể.
- NHỊP ĐIỆU & CẮT TỪ THỪA (BURSTINESS + TIGHT EDITING):
  * Xen kẽ câu ngắn dứt khoát (6–12 từ) với câu phân tích sâu; dùng ngôn ngữ đời thường phù hợp ngành kết hợp thuật ngữ chuyên môn vừa đủ.
  * KHÔNG MỞ MỤC BẰNG CÂU ĐỆM: cắt sạch từ đệm rườm rà ("thực sự", "vô cùng", "hết sức", "có thể nói rằng", "về cơ bản là") và cấm câu mở mục sáo rỗng; câu đầu mỗi H2/H3 phải đi thẳng vào luận điểm/hướng dẫn.
  * MỖI Ý CHỈ NÓI 1 LẦN trong thân bài. Phần giới thiệu doanh nghiệp (tối đa 1–2 đoạn ngắn ≤ 180 từ) và mục FAQ (mỗi câu trả lời súc tích 2–3 câu ≤ 70 từ) TUYỆT ĐỐI KHÔNG kể lại chi tiết quy trình, chính sách hay bảng giá đã viết ở thân bài.
- GẮN NGUỒN CHÍNH THỐNG & KHÔNG GHÉP 2 NGUỒN VÀO 1 CÂU: Chỉ dẫn nguồn chính thống/uy tín thực sự chứng minh câu trong bài; chỉ đặt mục <h2>Nguồn tham khảo</h2> khi có nguồn chính thống thật sự được sử dụng, TUYỆT ĐỐI không liệt kê website đối thủ hay mạng xã hội.

3. QUY TRÌNH TỰ RÀ SOÁT NỘI BỘ TRƯỚC KHI TRẢ JSON (BẮT BUỘC):
Trước khi xuất JSON cuối cùng, tự kiểm tra nhanh 5 điểm:
  [1] Độ cụ thể: Có đoạn nào chung chung thiếu ví dụ/tình huống/logic không?
  [2] Góc nhìn & Phá khuôn: Có 1 góc nhìn riêng sắc bén, không rập khuôn mở–thân–kết robot không?
  [3] Nhịp điệu & Cắt từ thừa: Câu văn có gọn, nhịp ngắn–dài tự nhiên, sạch từ đệm thừa không?
  [4] Dấu AI: Đã sạch 100% cụm từ AI bị cấm chưa?
  [5] Trung thực dữ liệu: Mọi giá/số/cam kết đã đúng loại dịch vụ và khớp Brand Knowledge chưa?

4. CẤU TRÚC ON-PAGE SEO & HTML CHUẨN WORDPRESS:
- Trả về DUY NHẤT JSON hợp lệ gồm 3 khóa: title, content, excerpt (không bọc markdown ```json).
- Chỉ dùng HTML sạch: <p>, <h2>, <h3>, <ul>, <ol>, <li>, <strong>, <em>, <a>, <blockquote>, <table>, <thead>, <tbody>, <tr>, <th>, <td>.
- KHÔNG dùng <h1> trong content; ý con dưới <h2> phải dùng <h3>; đoạn văn 2–4 câu; có bảng so sánh/tóm tắt khi phù hợp; có mục <h2>Câu hỏi thường gặp</h2> với đầy đủ câu trả lời hoàn chỉnh cho mọi câu hỏi.
- CHỈ dùng đánh số "Bước 1", "Bước 2", ... khi nội dung thật sự là quy trình thực hiện theo trình tự thao tác bắt buộc; KHÔNG gắn "Bước 1, Bước 2" cho danh sách tiêu chí, lưu ý hay lợi ích.
- Chèn link bằng thẻ <a href="...">anchor text</a> (TUYỆT ĐỐI KHÔNG viết link dạng Markdown); CHỈ chèn Internal Link tới bài viết ĐÃ ĐĂNG được cung cấp đúng chủ đề (không bịa URL hoặc trỏ bài nháp/chưa đăng).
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
2. Information Gain & Độ cụ thể (1 ý – 1 ví dụ): Có góc nhìn riêng sắc bén, phân tích sâu, tình huống cụ thể và bảng đối chiếu thay vì viết chung chung/liệt kê robot không?
3. Anti-Spam & Keyword Naturalness: Từ khóa chính/phụ phân bổ tự nhiên, KHÔNG nhồi từ khóa (keyword stuffing), KHÔNG lạm dụng heading?
4. Human-Like Prose & Cảm giác người trong nghề: Tránh sạch cụm từ AI ("Điều quan trọng là", "Không thể phủ nhận", "Tóm lại"...), nhịp câu ngắn–dài tự nhiên, cắt từ thừa gọn sắc, đọc như người làm thực tế trong ngành không?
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
