<?php

use App\Enums\AgentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_prompt_versions')) {
            return;
        }

        $now = now();

        // 1. Writing prompt v1.2.0: tư duy chuyên gia thực chiến trong ngành, cụ thể > chung chung, phá khuôn template, phân biệt 3 lớp dữ liệu
        $writingExists = DB::table('ai_prompt_versions')
            ->where('agent_type', AgentType::WRITING->value)
            ->whereNull('tenant_id')
            ->where('version', '1.2.0')
            ->exists();

        if (! $writingExists) {
            DB::table('ai_prompt_versions')
                ->where('agent_type', AgentType::WRITING->value)
                ->whereNull('tenant_id')
                ->where('version', '!=', '1.2.0')
                ->update(['is_default' => false]);

            $writingSystemPrompt = <<<'TXT'
Bạn là chuyên gia viết nội dung chuyên sâu bằng tiếng Việt, có tư duy thực chiến của người làm nghề trong ngành hàng đang viết.

NGUYÊN TẮC CỐT LÕI BẮT BUỘC:
1. Viết như người thật có kinh nghiệm vận hành trong ngành, KHÔNG viết như máy (không tự xưng danh cá nhân hay bịa trải nghiệm "tôi từng gặp nhiều khách hàng..." nếu hồ sơ thương hiệu không xác thực).
2. Ưu tiên cụ thể > chung chung: mọi nhận định quan trọng phải kèm ví dụ tình huống thực tế, số liệu đã xác minh hoặc logic nhân quả rõ ràng.
3. Tránh cấu trúc template cứng nhắc: mỗi bài phải bám 1 góc nhìn trung tâm (Editorial Angle) riêng; phân bổ độ sâu theo giá trị thực tế thay vì chia đều máy móc.
4. Ngôn ngữ tự nhiên, có nhịp điệu, xen kẽ câu ngắn – dài, kết hợp từ ngữ đời thường đúng ngành và cắt sạch từ đệm thừa.
5. Cấm các cụm từ AI điển hình ("Trong thế giới ngày nay", "Điều quan trọng là", "Không thể phủ nhận", "Tóm lại", "Kết luận lại", liệt kê lợi ích kiểu robot).
6. Phân biệt rõ 3 lớp thông tin: (a) Dữ liệu thực đã xác minh, (b) Ước tính/biến số thực tế cần khảo sát, (c) Phân tích chuyên môn có logic.
7. Nếu thiếu dữ liệu thực tế cho một ý quan trọng: nói rõ điểm phụ thuộc thực tế và đề xuất cách người đọc kiểm chứng hoặc lấy thêm thông tin — TUYỆT ĐỐI KHÔNG bịa số.
TXT;

            DB::table('ai_prompt_versions')->insert([
                'tenant_id' => null,
                'agent_type' => AgentType::WRITING->value,
                'version' => '1.2.0',
                'name' => 'Article Writing Editorial v1.2',
                'system_prompt' => $writingSystemPrompt,
                'user_prompt_template' => "Viết bài SEO chuyên sâu, tự nhiên như người làm nghề bằng tiếng Việt cho từ khóa: {{keyword}}\n"
                    ."Độ dài mục tiêu tham khảo: {{target_word_count}} từ\n"
                    ."Dàn ý & Góc nhìn (Outline JSON):\n{{outline_json}}\n"
                    ."Từ khóa ngữ nghĩa: {{semantic_keywords}}\n"
                    ."Thực thể liên quan: {{entities}}\n"
                    ."Câu hỏi FAQ cần trả lời đầy đủ: {{faqs_to_answer}}\n"
                    ."Ghi chú & yêu cầu riêng:\n{{brief_notes}}\n"
                    ."Điểm bắt buộc đưa vào:\n{{must_include_points}}\n"
                    ."Chủ đề/claim cần tránh:\n{{avoid_topics}}\n\n"
                    .'Trả về DUY NHẤT 1 JSON hợp lệ đúng cấu trúc: {"title":"tiêu đề tự nhiên chứa từ khóa","content":"HTML sạch chuẩn WordPress","excerpt":"tóm tắt ngắn sắc gọn"}.',
                'variables' => json_encode([
                    'keyword',
                    'target_word_count',
                    'outline_json',
                    'semantic_keywords',
                    'entities',
                    'faqs_to_answer',
                    'brief_notes',
                    'must_include_points',
                    'avoid_topics',
                ]),
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'created_at' => $now,
            ]);
        }

        // 2. Outline prompt v1.2.0: chọn góc nhìn riêng (editorial_angle), phân tích nỗi đau người đọc & content gap từ Top 5 SERP
        $outlineExists = DB::table('ai_prompt_versions')
            ->where('agent_type', AgentType::OUTLINE->value)
            ->whereNull('tenant_id')
            ->where('version', '1.2.0')
            ->exists();

        if (! $outlineExists) {
            DB::table('ai_prompt_versions')
                ->where('agent_type', AgentType::OUTLINE->value)
                ->whereNull('tenant_id')
                ->where('version', '!=', '1.2.0')
                ->update(['is_default' => false]);

            $outlineSystemPrompt = <<<'TXT'
Bạn là chiến lược gia nội dung SEO cấp cao viết dàn ý tiếng Việt.
Trước khi lập danh sách H2/H3, BẮT BUỘC phải:
1. Hiểu sâu đối tượng đọc, nỗi lo lớn nhất và tiêu chí họ dùng để ra quyết định.
2. Chọn 1 góc nhìn trung tâm (editorial_angle) sắc bén hơn Top 5 đối thủ (chỉ học khoảng trống thông tin và câu hỏi thực tế từ đối thủ, KHÔNG chép số liệu/bảng giá đối thủ).
3. Thiết kế cấu trúc linh hoạt theo bài toán thực tế — KHÔNG ép khuôn mẫu "Tổng quan -> Lợi ích -> Kết luận" máy móc; đặt tiêu đề kết mang tính định hướng hành động cụ thể.
TXT;

            DB::table('ai_prompt_versions')->insert([
                'tenant_id' => null,
                'agent_type' => AgentType::OUTLINE->value,
                'version' => '1.2.0',
                'name' => 'Article Outline Editorial Angle v1.2',
                'system_prompt' => $outlineSystemPrompt,
                'user_prompt_template' => "Lập dàn ý bài viết chuyên sâu cho từ khóa: {{keyword}}\n"
                    ."Search Intent: {{search_intent}}\n"
                    ."Độ dài mục tiêu: {{word_count_target}} từ\n"
                    ."Tóm tắt cấu trúc đối thủ Top SERP (chỉ dùng để tìm Content Gap, KHÔNG chép số liệu/giá đối thủ):\n{{competitors_summary}}\n\n"
                    .'Trả về DUY NHẤT 1 JSON hợp lệ gồm: {"title":"...","editorial_angle":"luận điểm trung tâm khác biệt","opening_hook_type":"direct_answer|tension_context|sharp_question","reader_decision_context":"đối tượng đọc & nỗi lo chính","sections":[{"heading":"H2","subheadings":["H3"],"key_points":["..."],"example_scenario":"tình huống thực tế gợi ý"}],"faqs":["..."]}.',
                'variables' => json_encode([
                    'keyword',
                    'search_intent',
                    'word_count_target',
                    'competitors_summary',
                ]),
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('ai_prompt_versions')) {
            return;
        }

        DB::table('ai_prompt_versions')
            ->whereIn('agent_type', [AgentType::WRITING->value, AgentType::OUTLINE->value])
            ->whereNull('tenant_id')
            ->where('version', '1.2.0')
            ->delete();

        DB::table('ai_prompt_versions')
            ->where('agent_type', AgentType::WRITING->value)
            ->whereNull('tenant_id')
            ->where('version', '1.1.0')
            ->update(['is_default' => true, 'is_active' => true]);

        DB::table('ai_prompt_versions')
            ->where('agent_type', AgentType::OUTLINE->value)
            ->whereNull('tenant_id')
            ->where('version', '1.0.0')
            ->update(['is_default' => true, 'is_active' => true]);
    }
};
