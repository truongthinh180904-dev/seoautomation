<?php

namespace App\Services\Brand;

use App\Models\BrandKnowledgeBase;

/**
 * Kho 4 bộ Editorial Style Playbook được chưng cất từ chuẩn biên tập B2B, báo chí và góc nhìn chuyên sâu.
 * Thiết kế gọn (~700-950 token/playbook kèm Few-Shot) để tối ưu Anthropic Prompt Caching
 * thay vì nạp hàng trăm bài mẫu gây loãng ngữ cảnh.
 */
class EditorialStylePlaybookRegistry
{
    public const PLAYBOOK_B2B_THOUGHT_LEADERSHIP = 'b2b_thought_leadership';

    public const PLAYBOOK_EDITORIAL_JOURNALISM = 'editorial_journalism';

    public const PLAYBOOK_PRACTICAL_ADVISOR = 'practical_advisor';

    public const PLAYBOOK_PERSPECTIVE_ESSAY = 'perspective_essay';

    /**
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        return [
            self::PLAYBOOK_B2B_THOUGHT_LEADERSHIP => [
                'key' => self::PLAYBOOK_B2B_THOUGHT_LEADERSHIP,
                'name' => 'Chuyên gia phân tích B2B (Base Resources / Brands Vietnam)',
                'best_for' => ['B2B', 'service_landing_page', 'commercial_article', 'transactional_article', 'pillar_page'],
                'voice_and_tone' => 'Sắc sảo, điềm tĩnh, tư duy quản trị rủi ro và chi phí thực tế; nói thẳng vấn đề người ra quyết định đang vướng thay vì quảng cáo sáo rỗng.',
                'argument_framework' => 'Bối cảnh bài toán vận hành -> Cái giá/rủi ro của lựa chọn sai -> Phân tích cơ chế & tiêu chí kiểm chứng -> Kịch bản áp dụng theo quy mô -> Định hướng quyết định & CTA tự nhiên.',
                'rhythm_and_diction' => 'Xen kẽ câu chốt ngắn (7–12 từ) với câu phân tích nhân quả. Dùng từ ngữ quản trị và vận hành thực tế (ngân sách, nghiệm thu, khoảng trống vận hành, rủi ro pháp lý), bỏ từ đệm hành chính.',
                'opening_patterns' => [
                    'Trả lời thẳng con số thật kèm biến số quyết định chi phí (khi người đọc tìm bảng giá).',
                    'Đặt ra tình huống đánh đổi thực tế mà người quản lý hay gặp phải trước khi giải thích chi tiết.',
                ],
                'closing_pattern' => 'Không đặt tiêu đề "Kết luận" khô cứng; dùng tiêu đề định hướng hành động (vd: "Nên chọn phương án nào cho mô hình của bạn?") và gợi ý bước khảo sát/kiểm chứng cụ thể.',
                'few_shot_examples' => [
                    'Mở bài sắc gọn: "Hai tòa nhà cùng quy mô 20 tầng vẫn có thể chênh nhau hàng chục triệu mỗi tháng tiền an ninh. Khác biệt hiếm khi nằm ở đơn giá từng người, mà nằm ở số lối ra vào, cách chia ca và mức độ rủi ro tại hầm xe giờ cao điểm."',
                    'Chuyển đoạn phân tích đánh đổi: "Đơn giá thấp trên giấy không đồng nghĩa chi phí vận hành rẻ. Nếu một chốt trực bị bỏ trống 15 phút lúc giao ca, toàn bộ khoản tiết kiệm cả quý có thể mất sạch chỉ sau một sự cố tài sản."',
                    'Kết bài hướng hành động: "Thay vì chốt vội theo con số trung bình, Ban Quản Lý nên bắt đầu từ một buổi khảo sát thực tế sơ đồ cổng, hầm xe và khung giờ cao điểm để có phương án chốt trực vừa đủ ngân sách."',
                ],
            ],
            self::PLAYBOOK_EDITORIAL_JOURNALISM => [
                'key' => self::PLAYBOOK_EDITORIAL_JOURNALISM,
                'name' => 'Báo chí phân tích sắc gọn (VnExpress / Thanh Niên)',
                'best_for' => ['informational_article', 'local_seo_article', 'listicle'],
                'voice_and_tone' => 'Khách quan, trực diện, gọn chữ, trọng dữ kiện và dẫn chứng cụ thể; tạo niềm tin nhờ sự rõ ràng, không tô hồng.',
                'argument_framework' => 'Kết luận/Dữ kiện chính ngay đầu bài -> Bối cảnh thực tế tại địa phương/ngành -> Phân tách từng yếu tố cốt lõi -> Quy định/Chuẩn mực đối chiếu -> Lưu ý kiểm chứng cho người đọc.',
                'rhythm_and_diction' => 'Câu ngắn, chủ vị rõ ràng, động từ mạnh; mỗi đoạn 2–3 câu. Hạn chế tính từ cảm thán ("tuyệt vời", "đẳng cấp", "hoàn hảo").',
                'opening_patterns' => [
                    'Mở bằng dữ kiện cốt lõi hoặc thực trạng rõ nét tại địa phương/ngành hàng.',
                    'Mở bằng câu trả lời trực diện 2 câu không vòng vo.',
                ],
                'closing_pattern' => 'Chốt ngắn bằng 2–3 tiêu chí kiểm tra thực tế trước khi người đọc ra quyết định.',
                'few_shot_examples' => [
                    'Mở bài báo chí gọn: "Tại các khu đô thị giáp khu công nghiệp, lưu lượng xe ra vào dồn cục vào khung 6h–8h và 17h–19h khiến bài toán kiểm soát an ninh khác hẳn chung cư nội đô."',
                    'Phân tách sự thật: "Hồ sơ pháp lý là điểm cần kiểm tra đầu tiên, trước cả bảng giá. Doanh nghiệp cung cấp dịch vụ bắt buộc có Giấy chứng nhận đủ điều kiện về an ninh, trật tự còn hiệu lực."',
                ],
            ],
            self::PLAYBOOK_PRACTICAL_ADVISOR => [
                'key' => self::PLAYBOOK_PRACTICAL_ADVISOR,
                'name' => 'Tư vấn thực chiến cho người mua (Checklist & So sánh)',
                'best_for' => ['B2C', 'how_to_guide', 'comparison_article', 'product_review'],
                'voice_and_tone' => 'Thân thiện, thực tế, đứng về phía người mua để chỉ rõ điểm nên kiểm tra và bẫy dễ vướng; dễ hiểu nhưng không hời hợt.',
                'argument_framework' => 'Nỗi lo thật của người mua -> So sánh thẳng ưu/nhược điểm từng lựa chọn -> Quy trình/Checklist kiểm tra từng bước -> Tình huống nên chọn / không nên chọn -> Gợi ý bước tiếp theo.',
                'rhythm_and_diction' => 'Ngôn ngữ đời thường dễ tiếp cận, kết hợp bảng so sánh và checklist ngắn gọn. Mỗi ý chính gắn 1 tình huống cụ thể người mua dễ hình dung.',
                'opening_patterns' => [
                    'Mở bằng câu hỏi trúng nỗi băn khoăn lớn nhất của người mua trước khi xuống tiền.',
                    'Mở bằng tình huống phổ biến khiến nhiều người chọn sai hoặc tốn thêm chi phí.',
                ],
                'closing_pattern' => 'Đặt tiêu đề dạng "Checklist nhanh trước khi ký hợp đồng / quyết định" kèm hướng dẫn liên hệ tư vấn nhẹ nhàng.',
                'few_shot_examples' => [
                    'Tình huống thực tế: "Nhiều người chỉ nhìn con số tổng mỗi tháng mà quên hỏi rõ đơn giá đã gồm đồng phục, bộ đàm và bảo hiểm chưa. Đến khi vận hành mới phát sinh tranh cãi từng khoản nhỏ."',
                    'Checklist cụ thể: "Khi đọc hợp đồng, hãy kiểm tra thẳng 3 dòng: thời gian thay người khi không đạt, giới hạn trách nhiệm bồi thường và quy trình bàn giao ca."',
                ],
            ],
            self::PLAYBOOK_PERSPECTIVE_ESSAY => [
                'key' => self::PLAYBOOK_PERSPECTIVE_ESSAY,
                'name' => 'Góc nhìn chuyên sâu & Phân tích đa chiều (Spiderum)',
                'best_for' => ['topic_cluster', 'opinion', 'thought_piece'],
                'voice_and_tone' => 'Sâu sắc, có chính kiến phân tích rõ ràng, biết đặt câu hỏi ngược lại lối nghĩ thông thường nhưng luôn bám logic và dữ liệu thật.',
                'argument_framework' => 'Nghịch lý/Hiểu lầm phổ biến -> Bóc tách nguyên nhân gốc rễ -> Góc nhìn thực tế từ vận hành -> Bài học ứng dụng -> Câu hỏi mở/Định hướng hành động.',
                'rhythm_and_diction' => 'Nhịp điệu linh hoạt, giàu liên kết ý giữa các đoạn; không liệt kê gạch đầu dòng khô khan mà dẫn dắt câu chuyện theo mạch lập luận.',
                'opening_patterns' => [
                    'Mở bằng một hiểu lầm phổ biến trong ngành và chỉ ra vì sao cách nghĩ đó dễ dẫn tới quyết định sai.',
                ],
                'closing_pattern' => 'Kết bằng một góc nhìn đọng lại giúp người đọc tự đánh giá lại tiêu chuẩn lựa chọn của chính mình.',
                'few_shot_examples' => [
                    'Phá khuôn mở bài: "Phần lớn khách hàng bắt đầu cuộc gọi đầu tiên bằng câu hỏi: bao nhiêu tiền một tháng? Nhưng với người vận hành lâu năm, câu hỏi quyết định thắng thua lại là: khi sự cố xảy ra lúc 2 giờ sáng, quy trình xử lý diễn ra trong bao lâu?"',
                ],
            ],
        ];
    }

    /**
     * Chọn Playbook phù hợp nhất cho Brand & Content Type (ưu tiên lựa chọn đã cấu hình trong brand_orientation.editorial_playbook).
     *
     * @return array<string, mixed>
     */
    public function resolveForBrand(?BrandKnowledgeBase $brand = null, ?string $contentType = null): array
    {
        $all = $this->all();

        $configured = strtolower(trim((string) data_get($brand?->brand_orientation, 'editorial_playbook', '')));
        if ($configured !== '' && isset($all[$configured])) {
            return $all[$configured];
        }

        if ($contentType && in_array($contentType, ['how_to_guide', 'comparison_article', 'product_review'], true)) {
            return $all[self::PLAYBOOK_PRACTICAL_ADVISOR];
        }

        if ($contentType && in_array($contentType, ['local_seo_article', 'listicle'], true)) {
            return $all[self::PLAYBOOK_EDITORIAL_JOURNALISM];
        }

        $businessModel = strtoupper(trim((string) ($brand?->business_model ?: data_get($brand?->business_profile, 'business_model', ''))));
        if ($businessModel === 'B2B') {
            return $all[self::PLAYBOOK_B2B_THOUGHT_LEADERSHIP];
        }

        if ($contentType === 'informational_article') {
            return $all[self::PLAYBOOK_EDITORIAL_JOURNALISM];
        }

        return $all[self::PLAYBOOK_B2B_THOUGHT_LEADERSHIP];
    }

    /**
     * @param  array<string, mixed>  $playbook
     */
    public function buildPromptBlock(array $playbook): string
    {
        if (empty($playbook)) {
            return '';
        }

        $lines = [
            '=== EDITORIAL STYLE PLAYBOOK (CHUẨN PHONG CÁCH BIÊN TẬP — HỌC NHỊP ĐIỆU & LẬP LUẬN, KHÔNG CHÉP SỐ LIỆU) ===',
            '- Phong cách áp dụng: '.($playbook['name'] ?? $playbook['key'] ?? 'Chuyên gia B2B'),
            '- Giọng văn & Tư duy: '.($playbook['voice_and_tone'] ?? ''),
            '- Mạch lập luận gợi ý: '.($playbook['argument_framework'] ?? ''),
            '- Nhịp điệu & Từ ngữ: '.($playbook['rhythm_and_diction'] ?? ''),
        ];

        if (! empty($playbook['opening_patterns']) && is_array($playbook['opening_patterns'])) {
            $lines[] = '- Kỹ thuật mở bài linh hoạt (chọn 1 kiểu khớp Search Intent): '.implode(' | ', $playbook['opening_patterns']);
        }
        if (! empty($playbook['closing_pattern'])) {
            $lines[] = '- Kỹ thuật kết bài (phá khuôn "Kết luận"): '.$playbook['closing_pattern'];
        }
        if (! empty($playbook['few_shot_examples']) && is_array($playbook['few_shot_examples'])) {
            $lines[] = '- Đoạn mẫu minh họa nhịp văn (CHỈ học kỹ thuật diễn đạt, TUYỆT ĐỐI không sao chép nội dung):';
            foreach ($playbook['few_shot_examples'] as $example) {
                $lines[] = '  * '.$example;
            }
        }

        return implode("\n", $lines);
    }
}
