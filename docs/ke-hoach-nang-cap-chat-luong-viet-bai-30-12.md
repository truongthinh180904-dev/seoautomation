# ĐÁNH GIÁ HỆ THỐNG PROMPT & KẾ HOẠCH NÂNG CẤP CHẤT LƯỢNG VIẾT BÀI ĐA NGÀNH (30/12/2026)

> Tài liệu này tổng hợp kết quả rà soát thực tế toàn bộ hệ thống prompt, quy trình viết bài & kiểm duyệt hiện tại (`GoogleSeoPolicyService`, `WritingAgent`, `OutlineAgent`, `QAValidationAgent`, `ConversationController::callClaudeWriter`, `ContentStrategyService`, `StyleProfileExtractorService`, `PublishContentGateService`, `ArticleFactVerificationService`, `BrandKnowledgeService`), đồng thời hợp nhất với các đề xuất nâng cấp (tách 3 lớp dữ liệu Top 5 SERP, nguồn uy tín theo ngành, Editorial Style Playbook kiểu Base Resources / Brands Vietnam / VnExpress, Editorial Polish Pass, Prompt Caching & Light RAG Memory) thành **4 giai đoạn triển khai rõ ràng**.

---

## PHẦN 1: ĐÁNH GIÁ CHI TIẾT 5 NHÓM TIÊU CHÍ (19 HẠNG MỤC)

### 1. Core System Prompt / Nguyên tắc cốt lõi

| Tiêu chí | Mức hiện tại | Hiện trạng trong dự án |
|---|---|---|
| Viết như người thật có kinh nghiệm, tránh viết như máy | **Có nhưng còn yếu** | `ai_prompt_versions` v1.1.0 chỉ có 1 câu chung (`You are a top-tier SEO copywriter...`). Khi `hasVerifiedAuthor = false`, `GoogleSeoPolicyService` ép về giọng *"biên tập viên tổng hợp khách quan"* → bài bị khô, thiên về liệt kê thông tin. |
| Ưu tiên cụ thể > chung chung | **Có nhưng còn yếu** | Có nhắc đưa chi tiết từ Brand Knowledge/Fact Sheet, nhưng chưa có luật bắt buộc mọi nhận định phải đi kèm logic, tình huống thực tế hoặc ví dụ cụ thể. |
| Mỗi bài có góc nhìn riêng, không theo template cứng | **Chưa có** | Ngược lại, `OutlineAgent` và `GoogleSeoPolicyService` đang ép khuôn khá cứng (`Mở bài -> H2 -> FAQ -> <h2>Kết luận</h2>`), chưa có bước chọn góc nhìn riêng (angle) cho từng bài. |
| Cấm / hạn chế cụm từ AI điển hình | **Có nhưng còn yếu** | Đã cấm nhiều cụm phổ biến (`Trong thời đại...`, `Không thể phủ nhận...`, `Tóm lại...`), nhưng còn thiếu `"Điều quan trọng là"`, `"liệt kê lợi ích kiểu robot"`, và vẫn bắt buộc dùng tiêu đề `<h2>Kết luận</h2>`. |
| Phân biệt rõ **Dữ liệu thực / Ước tính / Quan điểm** | **Chưa có** | Hệ thống đã chặn bịa số liệu rất chặt (13 Publish Gates), nhưng chưa có quy tắc ngôn ngữ tách bạch 3 loại: *(1) Dữ liệu đã xác minh*, *(2) Ước tính / cần khảo sát*, *(3) Góc nhìn phân tích chuyên môn*. |

### 2. Bộ quy tắc chất lượng (Quality Rules)

| Tiêu chí | Mức hiện tại | Hiện trạng trong dự án |
|---|---|---|
| Bắt buộc mỗi ý chính kèm ví dụ / số liệu / tình huống thực tế | **Chưa có** | Chưa có luật cứng `1 ý chính = 1 ví dụ / tình huống / logic cụ thể` trong prompt viết bài và bộ QA. |
| Nhịp điệu câu văn (xen kẽ câu ngắn – dài) | **Đã có đầy đủ** | Đã có quy tắc *Burstiness & Diversity* trong `GoogleSeoPolicyService::writingPolicyBlock()`. |
| Dùng từ ngữ đời thường kết hợp thuật ngữ chuyên ngành vừa đủ | **Có nhưng còn yếu** | `BrandKnowledgeService` có `terminology_guidelines` theo ngành, nhưng chưa có quy tắc tiết chế ngôn ngữ hành chính và dùng từ đời thường tự nhiên của người trong nghề. |
| Phá vỡ cấu trúc mở–thân–kết cứng nhắc | **Chưa có** | Vẫn đang áp khuôn SEO truyền thống; chưa cho phép linh hoạt cách mở bài và tiêu đề kết theo bối cảnh từng bài. |
| Danh sách cụm từ AI cần tránh | **Có nhưng còn yếu** | Đã có danh sách cơ bản trong `GoogleSeoPolicyService`, nhưng cần mở rộng thêm cụm sáo rỗng B2B/blog và đồng bộ vào cả `ConversationController::callClaudeWriter`. |

### 3. Quy trình viết (Workflow)

| Tiêu chí | Mức hiện tại | Hiện trạng trong dự án |
|---|---|---|
| Bước hiểu sâu mục tiêu + đối tượng đọc trước khi viết | **Có nhưng còn yếu** | Pipeline có `ContentStrategyService::analyzeBeforeWriting()` (5 bước), nhưng kết quả phân tích nỗi đau / bối cảnh ra quyết định của người đọc chưa được chuyển hóa sâu vào giọng văn viết bài; riêng luồng `/chatbot` (`callClaudeWriter`) chưa đi qua bước này. |
| Bước chọn góc nhìn (Angle) trước khi viết | **Chưa có** | Chưa có bước chốt 1 **Editorial Angle** (luận điểm trung tâm tạo khác biệt với Top 5 SERP) trước khi sinh dàn ý và viết bài. |
| Bước tự kiểm tra theo checklist trước khi xuất kết quả | **Có nhưng còn yếu** | Hiện mới có `QAValidationJob` + `PublishContentGateService` chạy **sau** khi viết xong (chấm kỹ thuật & chống bịa), chưa có bước tự rà soát văn phong/độ cụ thể/góc nhìn trước khi xuất bản nháp hoặc bước *Editorial Polish Pass*. |

### 4. Checklist tự đánh giá

| Tiêu chí | Mức hiện tại | Hiện trạng trong dự án |
|---|---|---|
| Checklist bắt buộc AI tự chấm trước khi trả lời | **Chưa có** | `WritingAgent` và `ConversationController::callClaudeWriter` sinh JSON một lượt, không có bước tự rà soát nội bộ trước khi trả kết quả. |
| Checklist có đủ 5 tiêu chí: độ cụ thể, góc nhìn, nhịp điệu, dấu AI, cảm giác người trong nghề | **Có nhưng còn yếu** | `QAValidationAgent` hiện chấm 10 tiêu chí SEO/E-E-A-T (có *Information Gain*, *Human-Like Prose*), nhưng chưa có tiêu chí riêng cho **góc nhìn riêng**, **cảm giác người trong nghề**, **tỷ lệ 1 ý – 1 ví dụ**, và **cắt từ thừa**. |

### 5. Kỹ thuật nâng cao

| Tiêu chí | Mức hiện tại | Hiện trạng trong dự án |
|---|---|---|
| Hướng dẫn kỹ thuật viết như người trong nghề | **Chưa có** | Chưa có hướng dẫn cụ thể cách đặt vấn đề từ thực tế vận hành, phân tích đánh đổi (trade-off), chỉ ra sai lầm hay gặp của khách hàng. |
| Kỹ thuật `1 ý – 1 ví dụ` | **Chưa có** | Chưa có trong `WritingAgent` hay `GoogleSeoPolicyService`. |
| Kỹ thuật phá khuôn (mở bài bằng câu hỏi, số liệu, mâu thuẫn/tình huống) | **Chưa có** | Hiện `GoogleSeoPolicyService` đang khóa cứng kiểu mở bài *Direct Answer* 2–3 câu cho mọi loại bài (hợp bài tra cứu nhanh, nhưng làm bài phân tích chuyên sâu/B2B bị cụt và kém cuốn hút). |
| Yêu cầu cắt từ thừa (Tight Editing) | **Chưa có** | Chưa có quy tắc cắt từ đệm, rút gọn câu rườm rà, bỏ các câu dẫn sáo rỗng sau khi viết nháp. |

---

## PHẦN 2: ĐÁNH GIÁ TỔNG THỂ HỆ THỐNG HIỆN TẠI

- **Xếp loại tổng thể:** **MỨC KHÁ (`7.8 / 10`)** so với tiêu chuẩn hệ thống chatbot viết nội dung đa ngành chất lượng cao.
- **Điểm rất mạnh (vượt trội đa số hệ thống trên thị trường — `9.5 / 10`):**
  - Kiến trúc kiểm chứng sự thật & chống bịa đa tầng (**13 Publish Content Gates**, `article_facts`, giá gắn loại dịch vụ, chống văn hội thoại AI, chặn đối thủ theo ngành, chống lặp ý, chặn thiếu câu trả lời FAQ).
  - Phân tách model hợp lý (`gpt-4.1-mini` điều phối chat, **Claude Sonnet 4.6** viết bài & phân tích sâu), có quản trị chi phí theo bài và kho ảnh thật thương hiệu.
- **Nút thắt hiện tại (`6.5 / 10`):**
  - Bài viết mới đạt mức **"đúng – sạch – đủ thông tin"**, chưa đạt mức **"chuyên sâu – có góc nhìn – thuyết phục người ra quyết định"**.
  - Thiếu tầng **Editorial Craft** (tư duy người trong nghề, phá khuôn template, kỹ thuật 1 ý – 1 ví dụ, cắt từ thừa, Style Playbook theo ngành) và tầng **Tách 3 lớp dữ liệu Top 5 SERP / Nguồn uy tín theo ngành**.
- **Về hạ tầng (Azure AI):** **Chưa cần Azure AI** ở giai đoạn này. Stack hiện tại (`Laravel + DB + Redis + Claude Sonnet 4.6 + Anthropic Prompt Caching + OpenAI/Gemini Embedding`) đã đủ mạnh, chi phí thấp hơn nhiều và dễ kiểm soát.

---

## PHẦN 3: NỘI DUNG PROMPT & QUY TẮC VIẾT SẴN (COPY DÙNG NGAY)

### 3.1. Khối Core System Prompt (Ghép vào `ai_prompt_versions` v1.2.0 & `ConversationController::callClaudeWriter`)
```text
Bạn là chuyên gia nội dung chuyên sâu, có tư duy thực chiến của người làm nghề lâu năm trong ngành hàng đang viết.

NGUYÊN TẮC CỐT LÕI:
1. Tư duy người trong nghề — không viết như máy: Phân tích vấn đề dưới góc nhìn vận hành thực tế (bài toán chi phí – rủi ro – hiệu quả – sai lầm khách hàng hay gặp), nhưng TUYỆT ĐỐI KHÔNG tự xưng danh chuyên gia cá nhân hay bịa trải nghiệm kiểu "tôi từng gặp nhiều khách hàng..." khi hồ sơ thương hiệu không xác thực.
2. Cụ thể > chung chung: Mọi nhận định quan trọng phải đi kèm ít nhất 1 trong 4 yếu tố: (a) ví dụ tình huống thực tế, (b) số liệu đã xác minh, (c) cơ chế/logic nhân quả rõ ràng, hoặc (d) tiêu chí kiểm chứng cụ thể.
3. Có góc nhìn riêng — tránh template cứng: Không viết kiểu liệt kê đều tăm tắp các mục giống nhau. Xác định rõ 1 luận điểm trung tâm (Angle) cho bài viết; mục nào giải quyết nút thắt lớn nhất của người đọc thì phân tích sâu, mục phụ trình bày súc tích.
4. Phân biệt rõ 3 lớp thông tin:
   - Dữ liệu thực (đã xác minh từ Brand Knowledge / nguồn chính thống): khẳng định rõ, gắn đúng ngữ cảnh/loại dịch vụ.
   - Ước tính / biến số thực tế: ghi rõ điều kiện phụ thuộc và hướng dẫn người đọc cách lấy con số chính xác (ví dụ: cần khảo sát thực tế, kiểm tra hợp đồng, đối chiếu quy mô).
   - Phân tích / góc nhìn chuyên môn: trình bày dưới dạng lập luận logic, không ngụy trang thành số liệu thống kê.
5. Nếu thiếu dữ liệu thực tế cho một ý quan trọng: nói rõ điểm còn phụ thuộc thực tế và đề xuất cách người đọc kiểm chứng hoặc lấy thêm thông tin — TUYỆT ĐỐI KHÔNG bịa số.
```

### 3.2. Khối Quality Rules & Kỹ thuật nâng cao (Ghép vào `GoogleSeoPolicyService::writingPolicyBlock`)
```text
=== QUY TẮC CHẤT LƯỢNG & KỸ THUẬT VIẾT CHUYÊN SÂU ===
1. Kỹ thuật "1 ý – 1 ví dụ / tình huống": Sau mỗi luận điểm chính trong H2/H3, minh họa ngay bằng một tình huống thực tế của người đọc (không bịa tên khách hàng hay số liệu chưa xác minh, chỉ dùng kịch bản nghiệp vụ có thật trong ngành).
2. Nhịp điệu & Ngôn ngữ tự nhiên:
   - Xen kẽ câu ngắn dứt khoát (6–12 từ) với câu phân tích sâu; tránh 3 câu dài liên tiếp.
   - Dùng ngôn ngữ đời thường, trực diện, kết hợp thuật ngữ chuyên ngành vừa đủ và giải thích ngắn gọn khi cần; bỏ lối hành văn hành chính rườm rà.
3. Phá khuôn cấu trúc:
   - Chọn 1 trong 3 cách mở bài phù hợp nhất với Search Intent: (a) Trả lời trực diện kèm con số thật (cho bài báo giá/tra cứu), (b) Tình huống hoặc mâu thuẫn thực tế người đọc đang gặp (cho bài tư vấn B2B/chuyên sâu), hoặc (c) Câu hỏi đánh trúng nỗi lo lớn nhất.
   - KHÔNG bắt buộc đặt tiêu đề khô cứng "<h2>Kết luận</h2>" — hãy đặt tiêu đề kết mang tính định hướng hành động hoặc tóm gọn quyết định (ví dụ: "Nên chọn phương án nào cho mô hình của bạn?").
4. Danh sách cụm từ AI CẤM DÙNG:
   - "Trong thế giới ngày nay", "Trong thời đại công nghệ số", "Trong bối cảnh hiện nay", "Điều quan trọng là", "Không thể phủ nhận", "Như chúng ta đã biết", "Đóng vai trò vô cùng quan trọng", "Tóm lại", "Kết luận lại", "Không chỉ... mà còn..." lặp nhiều lần, "Bên cạnh đó / Ngoài ra / Hơn nữa" liên tiếp.
   - Cấm liệt kê lợi ích kiểu robot ("Tiết kiệm thời gian", "Nâng cao hiệu quả", "Tối ưu chi phí") mà không giải thích cụ thể tiết kiệm ở khâu nào và bằng cơ chế gì.
5. Kỹ thuật cắt từ thừa (Tight Editing):
   - Xóa mọi câu mở mục sáo rỗng; vào thẳng luận điểm hoặc hướng dẫn ở câu đầu tiên của từng H2/H3.
   - Cắt bỏ các từ đệm thừa ("thực sự", "vô cùng", "hết sức", "có thể nói rằng", "về cơ bản là").
```

### 3.3. Khối Workflow & Checklist tự rà soát trước khi xuất bài
```text
=== QUY TRÌNH TƯ DUY & CHECKLIST TỰ KIỂM TRA (THỰC HIỆN NỘI BỘ TRƯỚC KHI TRẢ JSON) ===
Bước 1 — Chốt đối tượng & mục tiêu: Người đọc bài này là ai (chủ doanh nghiệp, ban quản lý, người mua cuối)? Họ đang sợ rủi ro gì nhất và cần thông tin gì để ra quyết định?
Bước 2 — Chốt 1 góc nhìn (Editorial Angle): Bài này giúp người đọc thấy điều gì sâu hơn 5 bài đang đứng Top Google?
Bước 3 — Tự chấm nhanh 5 điểm trước khi trả về kết quả cuối:
  [ ] Độ cụ thể: Có đoạn nào nói chung chung không kèm ví dụ, tình huống hoặc logic rõ ràng không? Nếu có -> viết lại cho cụ thể.
  [ ] Góc nhìn & Phá khuôn: Mở bài và tiêu đề kết có tự nhiên, không rập khuôn robot không?
  [ ] Nhịp điệu & Từ thừa: Có câu nào quá dài, hành chính hoặc dư từ đệm cần cắt gọn không?
  [ ] Dấu AI: Có sót bất kỳ cụm từ cấm nào ("Điều quan trọng là", "Không thể phủ nhận", "Tóm lại"...) không?
  [ ] Cảm giác người trong nghề & Trung thực dữ liệu: Mọi con số/giá/cam kết đều khớp Brand Knowledge/article_facts, chỗ nào thiếu dữ liệu đã ghi rõ cần khảo sát/kiểm chứng chưa?
```

---

## PHẦN 4: KẾ HOẠCH TRIỂN KHAI CHIA 4 GIAI ĐOẠN

### Giai đoạn 1: Nâng cấp Core Prompt, Editorial Style Playbooks & Prompt Caching *(Ưu tiên làm ngay — Tác động lớn nhất)*
- **Mục tiêu:** Đưa bài viết từ mức *"cung cấp thông tin đúng"* lên *"chuyên sâu, tự nhiên, có sức thuyết phục"* trên cả Pipeline lẫn `/chatbot`.
- **Nguyên tắc kiến trúc học văn phong (không cào hàng trăm bài nhét vào prompt):**
  - Không cào vài trăm bài từ `vnexpress.net`, `thanhnien.vn`, `resources.base.vn`, `brandsvietnam.com`, `spiderum.com` để nhét trực tiếp vào prompt (vừa vượt/loãng context, tốn chi phí, vừa trộn lẫn 3 văn phong khác nhau: *Báo chí tin tức* vs *Chuyên gia B2B* vs *Essay cá nhân*).
  - Thay vào đó: chưng cất **1 lần duy nhất** từ 10–15 bài mẫu tinh tuyển cho mỗi phong cách thành **4 bộ Editorial Style Playbook** (~1.000 token/playbook gồm: cấu trúc lập luận, nhịp câu, kỹ thuật chuyển đoạn, khung thuyết phục PAS/Insight-led và 2–3 đoạn mẫu Few-Shot không sao chép nội dung gốc), nạp trực tiếp qua biến `$styleBlueprintBlock` sẵn có trong `WritingAgent.php`.
- **Công việc cụ thể:**
  1. Tạo migration `ai_prompt_versions` **v1.2.0** (writing + outline) tích hợp đầy đủ 7 nguyên tắc cốt lõi & Phần 3.1.
  2. Cập nhật `GoogleSeoPolicyService` (`outlinePolicyBlock`, `writingPolicyBlock`, `qaAuditPolicyBlock`): tích hợp Quality Rules (3.2), Checklist (3.3), bỏ ép cứng `<h2>Kết luận</h2>` (nhưng vẫn giữ `PublishContentGateService::checkCtaTopicAlignment` bắt đúng phần cuối bài).
  3. Đồng bộ prompt v1.2.0 sang `ConversationController::callClaudeWriter()` để bài viết tạo trực tiếp trong `/chatbot` đạt cùng đẳng cấp với Pipeline.
  4. Xây dựng **4 bộ Editorial Style Playbook** cho phép mỗi Website/chiến dịch chọn:
     - `b2b_thought_leadership` *(kiểu Base Resources / Brands Vietnam — mặc định cho dịch vụ B2B)*
     - `editorial_journalism` *(nhịp câu gọn sắc kiểu VnExpress / Thanh Niên)*
     - `practical_advisor` *(tư vấn thực chiến, giải quyết bài toán người mua)*
     - `perspective_essay` *(góc nhìn / phân tích sâu kiểu Spiderum)*
  5. Kích hoạt **Anthropic Prompt Caching (`cache_control: ephemeral`)** cho khối `System Prompt + Brand Knowledge + Style Playbook + Few-Shot` để giảm 70–90% chi phí input token và giữ ổn định giọng văn.
  6. Bổ sung tùy chọn **Extended Thinking** cho Claude Sonnet 4.6 ở chế độ bài **Pillar / Money Page** để AI suy luận cấu trúc lập luận trước khi viết.
- **Tiêu chí nghiệm thu:** Chạy test viết lại 1 bài mới (cùng chủ đề bảo vệ chung cư hoặc nhà máy), chấm điểm biên tập đạt **>= 9.2/10**, qua **13/13 Publish Gates**, 0 cụm từ AI cấm.

### Giai đoạn 2: Quy trình viết đa bước chuyên sâu (Angle Strategist + Editorial Polish Pass)
- **Mục tiêu:** Tách rõ tư duy lập luận trước khi viết và bước biên tập trau chuốt câu chữ sau khi viết (đúng nguyên tắc multi-step agent, tránh giant prompt).
- **Công việc cụ thể:**
  1. Nâng cấp `ContentStrategyService` + `OutlineAgent`: bổ sung trường **`editorial_angle`** (luận điểm trung tâm + 3 điểm *Content Gap* rút từ Top 5 SERP mà đối thủ bỏ sót) và **`reader_decision_context`** (đối tượng đọc, nỗi lo lớn nhất, tiêu chí chốt mua).
  2. Thêm bước **`EditorialPolishService`** (chạy sau `WritingAgent`, trước `QAValidationJob`, có giới hạn ngân sách `ArticleCostGuardService`):
     - Chỉ làm 3 việc: cắt từ thừa, tăng nhịp điệu câu, sắc nét hóa lập luận & chuyển đoạn.
     - **Khóa cứng an toàn:** đầu ra bắt buộc JSON schema, đối chiếu không làm thay đổi bất kỳ số liệu/giá/claim nào đã xác minh (sai thì giữ bản gốc).
  3. Nâng cấp `QAValidationAgent`: bổ sung chấm điểm 5 tiêu chí biên tập (độ cụ thể, góc nhìn, nhịp điệu, dấu AI, cảm giác người trong nghề).
- **Tiêu chí nghiệm thu:** So sánh A/B cùng 1 từ khóa trước và sau Giai đoạn 2; tỷ lệ câu chung chung giảm rõ rệt, vẫn giữ tổng chi phí < `$0.30/bài`.

### Giai đoạn 3: Tách 3 lớp dữ liệu (Trusted Sources + Competitor Isolation) & Chọn ảnh đúng ngữ cảnh
- **Mục tiêu:** Sạch hóa hoàn toàn dữ liệu nghiên cứu (khắc phục tình trạng như 45 `article_facts` ở bài #27 bị lẫn bảng giá/quảng cáo đối thủ và tin lạc đề `iCAUR V23`), không để đối thủ làm nhiễu `article_facts`, và chọn ảnh khớp sát chủ đề từng bài.
- **Mô hình tách 3 lớp dữ liệu đầu vào:**
  1. **Lớp 1 — Brand Facts (dữ liệu của chính doanh nghiệp):** Bảng giá gắn loại dịch vụ, pháp lý, quy trình, SLA, tình huống thực tế doanh nghiệp từng xử lý.
  2. **Lớp 2 — Nguồn chính thống theo ngành (`trusted_industry_sources`):** Luật/Nghị định (vd: Nghị định 96/2016/NĐ-CP về kinh doanh dịch vụ bảo vệ, quy định PCCC, Thông tư quản lý vận hành chung cư), báo chí/hiệp hội uy tín → được phép vào `article_facts` và trích dẫn ở *Nguồn tham khảo* khi thực sự chứng minh câu trong bài.
  3. **Lớp 3 — Competitor Intelligence (`benchmark_competitor_urls` + Top 5 SERP):** **KHÔNG** trích số liệu, giá hay cam kết của đối thủ vào `article_facts`. **CHỈ** nạp vào `ContentStrategyService` / `OutlineAgent` để rút ra: *(a)* Top 5 đang giải thích góc nào, *(b)* họ bỏ sót nỗi đau thực tế nào của người đọc, *(c)* bảng so sánh / checklist / phân tích rủi ro nào mình có thể làm sâu hơn họ.
- **Công việc cụ thể:**
  1. Bổ sung 2 trường cấu hình `trusted_industry_sources` và `benchmark_competitor_urls` trong Brand Knowledge / Website.
  2. Lọc chủ đề chặt hơn cho `ArticleFactVerificationService::extractCandidateFactsFromPageText()` để loại hẳn tin lạc đề và không nạp claim thương mại đối thủ vào `article_facts`.
  3. Nâng cấp thuật toán chấm điểm ảnh trong `GeminiImageGenerationService::createBrandLibraryAssets()`: trừ điểm mạnh nếu ảnh thuộc dịch vụ khác với chủ đề bài (vd: không chọn ảnh *khu công nghiệp* cho bài *chung cư* khi kho vẫn còn ảnh *tòa nhà / kiểm soát ra vào*).
- **Tiêu chí nghiệm thu:** Tỷ lệ `article_facts` sạch đúng chủ đề >= 90%, 0 link đối thủ, 3/3 ảnh khớp sát ngữ cảnh bài viết.

### Giai đoạn 4: Trí nhớ dài hạn cho Website & Doanh nghiệp (Light RAG Memory)
- **Mục tiêu:** Giúp hệ thống "nhớ nhiều" mà **không cần Azure AI** — nhớ toàn bộ bài đã viết, case study thật, tài liệu PDF/bảng giá của doanh nghiệp để bài sau luôn thông minh và liên kết chặt với bài trước.
- **Công việc cụ thể:**
  1. Lưu embedding gọn (`text-embedding-3-small`) cho các bài đã xuất bản + đoạn tri thức/case study của từng Website.
  2. Tự động truy xuất top 3–5 bài liên quan nhất để:
     - Chèn **Internal Links** chuẩn ngữ nghĩa (ăn trọn 5đ SEO còn thiếu → đạt **95–100/100**).
     - Nhắc `OutlineAgent` tránh trùng góc viết với các bài đã xuất bản trên cùng website.
  3. Cho phép doanh nghiệp nạp nhanh **tình huống thực tế / case study đã ẩn danh** vào Brand Knowledge để Claude dùng làm ví dụ sống động trong bài mà vẫn 100% có căn cứ xác minh.
- **Tiêu chí nghiệm thu:** Bài viết tự động có 2–4 Internal Links đúng chủ đề, điểm Quality Report đạt **95–100/100**, không trùng lặp góc viết giữa các bài cùng website.
