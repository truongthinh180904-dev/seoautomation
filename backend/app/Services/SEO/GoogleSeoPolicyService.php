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
   - DÙNG 1 KHUNG CẤU TRÚC THỐNG NHẤT XUYÊN SUỐT: TUYỆT ĐỐI KHÔNG vừa liệt kê "Các tiêu chí cốt lõi" ở H2 trên, rồi H2 dưới lại bắt đầu lại từ "Bước 1, Bước 2, Bước 3" với nội dung chồng lấn.
   - TUYỆT ĐỐI KHÔNG tự thêm chữ "Top", "Top N công ty" vào H1 nếu từ khóa gốc không yêu cầu bài Top hoặc chưa có danh sách đơn vị đã kiểm chứng.
   - BẮT BUỘC giữ NGUYÊN cụm từ khóa chính trong tiêu đề chính H1 và trong ít nhất 1 thẻ H2 trọng tâm (không đổi từ mở đầu kiểu "cách chọn" -> "bí quyết chọn", trừ trường hợp từ khóa bắt đầu bằng "top" mà thiếu nguồn kiểm chứng).
   - CHỈ dùng nhãn "Bước 1, Bước 2, ..." cho quy trình thực hiện theo trình tự thao tác/thời gian. KHÔNG gắn "Bước 1, Bước 2" cho tiêu chí đánh giá, lưu ý hay lợi ích.
   - Nếu từ khóa có địa danh cụ thể (tỉnh/thành phố/khu vực), lồng ghép ít nhất 1 góc phân tích sát đặc thù thị trường địa phương đó (mà KHÔNG bịa số liệu thống kê).
   - KHÔNG ép tiêu đề cuối bài là "Kết luận" khô cứng — hãy đặt tiêu đề mang tính định hướng hành động cụ thể kèm CTA phù hợp mục đích trang.
4. Bao gồm mục Câu hỏi thường gặp (FAQ) gồm 3–4 câu hỏi sát thắc mắc thật của người dùng và KHÔNG kéo dài dàn ý giả tạo chỉ để chạy số từ (với bài ~1.500–2.200 từ, giữ gọn 4–6 mục H2 chính để mỗi mục sắc nét và không bị vượt trần độ dài).
5. Phân tầng H3 rõ ràng để tăng khả năng quét nội dung (Scannability): Mỗi mục H2 trọng tâm (dài từ 220 từ trở lên) BẮT BUỘC chia thành 2–3 thẻ `<h3>` cụ thể giải quyết từng khía cạnh rõ ràng — TUYỆT ĐỐI KHÔNG để toàn bộ thân bài chỉ có H2 phẳng kèm các khối văn bản dài (wall of text).
TXT;
    }

    public function writingPolicyBlock(
        int $targetWordCount,
        int $minWordCount,
        int $maxWordCount,
        bool $hasVerifiedAuthor = false,
        int $keywordWordCount = 0
    ): string {
        $voiceInstruction = $hasVerifiedAuthor
            ? '- Viết tiếng Việt sắc sảo, giàu tính thực chiến của người làm nghề lâu năm, bám sát hồ sơ chuyên môn đã xác thực trong Brand Knowledge.'
            : '- Viết tiếng Việt tự nhiên, sắc sảo như một biên tập viên chuyên ngành am hiểu sâu vận hành thực tế (phân tích rõ bài toán chi phí – rủi ro – sai lầm thực tế), nhưng TUYỆT ĐỐI KHÔNG tự xưng danh cá nhân ("tôi là bác sĩ/chuyên gia...") hay bịa trải nghiệm cá nhân khi chưa có hồ sơ tác giả xác thực.';

        // Tính chính xác số lần xuất hiện từ khóa mục tiêu theo độ dài bài & số từ của từ khóa (100% đa ngành, giữ mật độ 1.0%–2.0%)
        $kwLen = max(2, $keywordWordCount > 0 ? $keywordWordCount : 6);
        $idealMinOcc = max(2, (int) ceil(($targetWordCount * 0.011) / $kwLen));
        $idealMaxOcc = max($idealMinOcc + 1, (int) floor(($targetWordCount * 0.019) / $kwLen));
        $idealMaxOcc = min(6, max(3, $idealMaxOcc));
        $kwFreqHint = $kwLen >= 8
            ? "đúng {$idealMinOcc}–{$idealMaxOcc} lần toàn bài (từ khóa dài >= 8 từ: CHỈ đặt 1 lần mở bài, ĐÚNG 1 thẻ H2 trọng tâm, và 0–1 lần tự nhiên ở thân/kết bài — KHÔNG lặp nguyên cụm vào 2 H2 khác nhau để tránh vượt mật độ 2.2%)"
            : "tự nhiên {$idealMinOcc}–{$idealMaxOcc} lần toàn bài (1 lần mở bài, 1 lần trong H2 trọng tâm, còn lại rải đều thân bài — đạt mật độ chuẩn 1.0%–2.0%)";

        return <<<TXT
=== TIÊU CHUẨN VIẾT BÀI CHUYÊN SÂU, PEOPLE-FIRST & E-E-A-T (BẮT BUỘC) ===

1. TUÂN THỦ CHỐNG SPAM & PHÂN BIỆT 3 LỚP DỮ LIỆU (ZERO HALLUCINATION — TUYỆT ĐỐI):
- KHÔNG Keyword Stuffing, KHÔNG Scaled Content Abuse / Thin Content, KHÔNG kéo dài vô nghĩa. Độ dài mục tiêu BẮT BUỘC khoảng {$targetWordCount} từ (nằm gọn trong giới hạn {$minWordCount}–{$maxWordCount} từ — TUYỆT ĐỐI KHÔNG vượt quá {$maxWordCount} từ).
- TUYỆT ĐỐI KHÔNG chèn mã tham chiếu nội bộ như [@Fact1], [Fact #1], [Source #1], [TODO...] vào bài viết.
- CẤM KHẲNG ĐỊNH TẦN SUẤT KHÔNG CÓ NGUỒN: TUYỆT ĐỐI KHÔNG viết các cụm thống kê mơ hồ như "nhiều vụ", "rất nhiều vụ", "hàng loạt vụ", "nhiều nhất", "phổ biến nhất", "chiếm đa số" khi không có số liệu & nguồn xác minh trong `article_facts`.
- DỮ KIỆN PHÁP LUẬT: CHỈ nêu quy định từ nguồn cơ quan nhà nước chính thức (.gov.vn, chinhphu.vn) và BẮT BUỘC nêu rõ số hiệu văn bản CÒN HIỆU LỰC (không viện dẫn mơ hồ "theo Nghị định về..." và TUYỆT ĐỐI không nêu quy định đã bãi bỏ như vốn pháp định 2 tỷ cho dịch vụ bảo vệ).
- CHÍNH SÁCH RIÊNG CỦA DOANH NGHIỆP: Mọi bảng giá, thời gian triển khai/thay thế/bảo hành, quy trình giao ca/bồi thường lấy từ Brand Knowledge là chính sách RIÊNG của doanh nghiệp — BẮT BUỘC ghi rõ tên doanh nghiệp NGAY TRONG CÂU/MỤC `<li>` NÊU CON SỐ ĐÓ, TUYỆT ĐỐI KHÔNG viết thành "tiêu chuẩn ngành", "nguyên tắc chung trong ngành", hay đưa mốc thời gian/giá riêng của doanh nghiệp vào danh sách checklist chung mà không ghi kèm tên doanh nghiệp. ĐA DẠNG CÁCH DIỄN ĐẠT KHI GẮN TÊN DOANH NGHIỆP (vd: "[Tên DN] áp dụng...", "Tại [Tên DN]...", "Hợp đồng của [Tên DN] quy định...", "Đội ngũ [Tên DN] triển khai...") — TUYỆT ĐỐI KHÔNG lặp máy móc cụm "Theo chính sách của [Tên DN]" quá 2 lần trong cả bài.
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
  * KHÔNG ép đặt tiêu đề khô cứng "<h2>Kết luận</h2>" — hãy đặt tiêu đề kết tự nhiên định hướng hành động (vd: "Nên chọn phương án nào cho mô hình của bạn?") kèm CTA **ĐÚNG CHỦ ĐỀ BÀI VIẾT**. Khi Brand Knowledge có sẵn Hotline, địa chỉ hoặc trang liên hệ xác minh, BẮT BUỘC nêu rõ thông tin liên hệ thật đó ngay trong đoạn CTA (không viết mơ hồ kiểu "liên hệ qua các kênh thông tin chính thức").
- CẤM TUYỆT ĐỐI CỤM TỪ AI ĐIỂN HÌNH: "Trong thế giới ngày nay", "Trong thời đại công nghệ số hiện nay", "Trong bối cảnh ngày càng phát triển", "Điều quan trọng là", "Không thể phủ nhận", "Như chúng ta đã biết", "Đóng vai trò vô cùng quan trọng", "Tóm lại", "Kết luận lại", lạm dụng "Không chỉ... mà còn...", lặp liên tiếp "Bên cạnh đó / Ngoài ra / Hơn nữa", và liệt kê lợi ích kiểu robot ("Tiết kiệm thời gian, nâng cao hiệu quả") mà không giải thích cơ chế cụ thể.
- NHỊP ĐIỆU & CẮT TỪ THỪA (BURSTINESS + TIGHT EDITING):
  * Xen kẽ câu ngắn dứt khoát (6–12 từ) với câu phân tích sâu; dùng ngôn ngữ đời thường phù hợp ngành kết hợp thuật ngữ chuyên môn vừa đủ.
  * KHÔNG MỞ MỤC BẰNG CÂU ĐỆM: cắt sạch từ đệm rườm rà ("thực sự", "vô cùng", "hết sức", "có thể nói rằng", "về cơ bản là") và cấm câu mở mục sáo rỗng; câu đầu mỗi H2/H3 phải đi thẳng vào luận điểm/hướng dẫn.
  * MỖI Ý CHỈ NÓI 1 LẦN trong thân bài. Phần giới thiệu doanh nghiệp (tối đa 1–2 đoạn ngắn ≤ 180 từ) và mục FAQ (mỗi câu trả lời súc tích 2–3 câu ≤ 70 từ) TUYỆT ĐỐI KHÔNG kể lại chi tiết quy trình, chính sách hay bảng giá đã viết ở thân bài.
- GẮN NGUỒN CHÍNH THỐNG & KHÔNG GHÉP 2 NGUỒN VÀO 1 CÂU: Chỉ dẫn nguồn chính thống/uy tín thực sự chứng minh câu trong bài; chỉ đặt mục <h2>Nguồn tham khảo</h2> khi có nguồn chính thống thật sự được sử dụng, TUYỆT ĐỐI không liệt kê website đối thủ hay mạng xã hội. Anchor text của nguồn tham khảo BẮT BUỘC mô tả rõ cơ quan ban hành & tên tài liệu/văn bản (vd: "Cổng Thông tin Chính phủ — Nghị định..."), KHÔNG để trần mỗi tên miền như "moc.gov.vn" hay "hcmcpv.org.vn".

3. QUY TRÌNH TỰ RÀ SOÁT NỘI BỘ TRƯỚC KHI TRẢ JSON (BẮT BUỘC):
Trước khi xuất JSON cuối cùng, tự kiểm tra nhanh 5 điểm:
  [1] Độ cụ thể: Có đoạn nào chung chung thiếu ví dụ/tình huống/logic không?
  [2] Góc nhìn & Phá khuôn: Có 1 góc nhìn riêng sắc bén, không rập khuôn mở–thân–kết robot không?
  [3] Nhịp điệu & Cắt từ thừa: Câu văn có gọn, nhịp ngắn–dài tự nhiên, sạch từ đệm thừa không?
  [4] Dấu AI: Đã sạch 100% cụm từ AI bị cấm chưa?
  [5] Trung thực dữ liệu: Mọi giá/số/cam kết đã đúng loại dịch vụ và khớp Brand Knowledge chưa?

4. CẤU TRÚC ON-PAGE SEO, PHÂN BỔ TỪ KHÓA TỰ NHIÊN & TRÌNH BÀY DỄ ĐỌC (BẮT BUỘC):
- Trả về DUY NHẤT JSON hợp lệ gồm 3 khóa: title, content, excerpt (không bọc markdown ```json).
- PHÂN BỔ TỪ KHÓA CHÍNH TỰ NHIÊN (100% đa ngành, KHÔNG nhồi nhét):
  * GIỮ NGUYÊN cụm từ khóa chính (KHÔNG đổi từ đầu câu như đổi "cách chọn" thành "bí quyết chọn"/"muốn chọn", chỉ được viết chuẩn hóa dấu chấm địa danh như TP.HCM ↔ TPHCM).
  * Xuất hiện NGUYÊN CỤM trong Tiêu đề bài viết (`title`).
  * Xuất hiện NGUYÊN CỤM ngay trong **đoạn mở bài đầu tiên (80 từ đầu)** để định hướng rõ chủ đề cho người đọc và Google.
  * Xuất hiện NGUYÊN CỤM trong **đúng 1 thẻ `<h2>` trọng tâm** của thân bài (không nhồi cùng cụm nguyên văn vào nhiều thẻ H2).
  * Rải NGUYÊN CỤM từ khóa chính {$kwFreqHint}, xen kẽ từ đồng nghĩa/LSI. Không bao giờ chỉ xuất hiện 1 lần trong toàn bài và không vượt quá 2.2% mật độ.
- TRÌNH BÀY TRỰC QUAN & DỄ QUÉT TRÊN DI ĐỘNG (SCANNABILITY — CẤM WALL OF TEXT):
  * Chỉ dùng HTML sạch: <p>, <h2>, <h3>, <ul>, <ol>, <li>, <strong>, <em>, <a>, <blockquote>, <table>, <thead>, <tbody>, <tr>, <th>, <td>.
  * KHÔNG dùng <h1> trong content; ý con dưới <h2> PHẢI chia thành các thẻ <h3> rõ ràng (bài ~2.000 từ cần tối thiểu 5–8 thẻ <h3> phân bổ trong các mục H2 trọng tâm, chưa tính câu hỏi FAQ); MỖI ĐOẠN `<p>` ngắn gọn **2–4 câu (tối đa ~90–100 từ, tuyệt đối không viết đoạn > 120 từ)**, câu rõ ý (TB 14–22 từ/câu).
  * BẮT BUỘC đa dạng định dạng trong thân bài: có ít nhất **1 bảng so sánh/đối chiếu (`<table>`)**, ít nhất **1–2 danh sách có dấu đầu dòng hoặc đánh số (`<ul>` / `<ol>`)** (như checklist kiểm tra, dấu hiệu cảnh báo, bước thực hiện), dùng `<strong>` nhấn mạnh cụm từ khóa/ý chốt quan trọng (1–2 lần/mục), và **1 thẻ `<blockquote>`** cho lưu ý thực chiến quan trọng nhất. Trong bảng biểu, BẮT BUỘC kiểm tra tính nhất quán toán học giữa các dòng (tỷ lệ nhân sự/đơn vị/giá của gói nhỏ phải khớp đúng tỷ lệ với gói lớn — TUYỆT ĐỐI KHÔNG sao chép nhầm số nhân sự của gói 4 vị trí sang dòng 1 vị trí).
  * Có mục `<h2>Câu hỏi thường gặp</h2>` với 3–4 câu hỏi `<h3>` + câu trả lời `<p>` súc tích (2–3 câu) khớp hoàn toàn dữ kiện bài viết. Đặt mục tổng kết/CTA hành động **TRƯỚC** `<h2>Câu hỏi thường gặp</h2>` để mục FAQ nằm gọn ở cuối bài (ngay trước Nguồn tham khảo nếu có).
- CHỈ dùng đánh số "Bước 1", "Bước 2", ... khi nội dung thật sự là quy trình thực hiện theo trình tự thao tác bắt buộc; KHÔNG gắn "Bước 1, Bước 2" cho danh sách tiêu chí, lưu ý hay lợi ích.
- Chèn link bằng thẻ <a href="...">anchor text</a> (TUYỆT ĐỐI KHÔNG viết link dạng Markdown); CHỈ chèn Internal Link tới URL ĐÃ ĐĂNG / HTTP 200 được cung cấp trong trí nhớ hệ thống, phân bổ rải đều vào các mục H2 đúng ngữ cảnh (KHÔNG dồn tất cả link vào 1 đoạn cuối).
- NẾU từ khóa có địa danh cụ thể, lồng ghép bối cảnh thị trường địa phương tự nhiên vào phân tích (mà tuyệt đối không bịa thống kê).
- KHI bài viết nhắc "checklist ở trên" hoặc "bảng ở trên", PHẢI đảm bảo checklist (`<ul>`/`<ol>`) hoặc `<table>` đó THỰC SỰ tồn tại ở phía trên.
TXT;
    }

    public function seoMetadataPolicyBlock(): string
    {
        return <<<'TXT'
=== CHUẨN GOOGLE TITLE LINKS, META DESCRIPTION & FAQ ===
1. seo_title (BẮT BUỘC dài từ 48 đến 60 ký tự — không ngắn hơn 45 ký tự và không dài quá 60 ký tự):
   - Độc nhất, mô tả chính xác giá trị cốt lõi của bài viết, chứa NGUYÊN CỤM từ khóa chính tự nhiên (ưu tiên gần đầu tiêu đề nhưng không gượng ép).
   - CHỈ ĐƯỢC HỨA THỨ BÀI VIẾT THỰC SỰ CÓ (Promise-Content Alignment): TUYỆT ĐỐI KHÔNG viết "Bảng giá", "Top N", "Địa chỉ cụ thể", "Bác sĩ khuyên", "Bảng so sánh", "Review" nếu trong nội dung bài không thực sự có phần/số liệu tương ứng.
   - Không giật tít sai sự thật, không lặp từ khóa vô nghĩa, không viết HOA toàn bộ; viết hoa đúng chuẩn chính tả tiếng Việt cho tên riêng & địa danh viết tắt (TP.HCM/TPHCM, Hà Nội, Bình Dương...), không để chữ thường kiểu `tphcm`.
2. seo_description (BẮT BUỘC dài từ 130 đến 158 ký tự):
   - Chứa từ khóa chính tự nhiên, tóm tắt lợi ích/câu trả lời thực sự có trong bài kèm lời kêu gọi hành động nhẹ (vd: "Xem chi tiết...", "Tìm hiểu ngay..."); tuyệt đối không hứa hẹn thông tin không xuất hiện trong nội dung.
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
