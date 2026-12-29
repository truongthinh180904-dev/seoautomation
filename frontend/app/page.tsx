'use client';

import React from 'react';
import Link from 'next/link';
import {
  Sparkles,
  ArrowRight,
  CheckCircle2,
  Zap,
  Globe,
  FileText,
  Search,
  Layers,
  BarChart3,
  BotMessageSquare,
  ShieldCheck,
  TrendingUp,
  Coins,
  Award,
  ChevronRight,
  Star,
  Users,
  LayoutDashboard,
  LogIn,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useAuthStore } from '@/stores/authStore';

export default function HomePage() {
  const isAuthenticated = useAuthStore((state) => state.isAuthenticated);
  const user = useAuthStore((state) => state.user);

  return (
    <div className="min-h-screen bg-[#f0f4f9] text-slate-800 font-sans selection:bg-blue-100 selection:text-blue-900">
      {/* ========================================================= */}
      {/* 1. TOP HEADER / NAVBAR                                    */}
      {/* ========================================================= */}
      <header className="sticky top-0 z-50 bg-white/90 backdrop-blur-md border-b border-slate-200/80 shadow-2xs">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-18 flex items-center justify-between">
          {/* Logo Brand */}
          <Link href="/" className="flex items-center gap-3 group">
            <div className="grid grid-cols-2 gap-1 p-2 rounded-2xl bg-blue-50 group-hover:bg-blue-100 transition-colors shadow-2xs">
              <span className="w-2.5 h-2.5 rounded-xs bg-blue-600" />
              <span className="w-2.5 h-2.5 rounded-xs bg-sky-400" />
              <span className="w-2.5 h-2.5 rounded-xs bg-indigo-500" />
              <span className="w-2.5 h-2.5 rounded-xs bg-blue-700" />
            </div>
            <div className="flex flex-col">
              <span className="text-xl font-black tracking-tight text-slate-900">
                Aura<span className="text-blue-600">SEO</span>
              </span>
              <span className="text-[10px] font-bold text-slate-400 tracking-wider">
                AI Content & SEO Automation Suite
              </span>
            </div>
          </Link>

          {/* Navigation Links */}
          <nav className="hidden md:flex items-center gap-8 text-sm font-semibold text-slate-600">
            <a href="#features" className="hover:text-blue-600 transition-colors">
              Tính năng
            </a>
            <a href="#nha-khoa" className="hover:text-blue-600 transition-colors">
              Giải pháp Nha Khoa
            </a>
            <a href="#workflow" className="hover:text-blue-600 transition-colors">
              Quy trình AI
            </a>
            <a href="#pricing" className="hover:text-blue-600 transition-colors">
              Bảng giá
            </a>
          </nav>

          {/* Action CTA Buttons */}
          <div className="flex items-center gap-3">
            {isAuthenticated ? (
              <Button
                asChild
                className="rounded-full bg-blue-600 hover:bg-blue-700 text-white font-bold px-5 shadow-sm transition-all"
              >
                <Link href="/dashboard" className="flex items-center gap-2">
                  <LayoutDashboard className="w-4 h-4" />
                  <span>Vào Dashboard ({user?.name || 'Tài khoản'})</span>
                </Link>
              </Button>
            ) : (
              <>
                <Button
                  asChild
                  variant="ghost"
                  className="rounded-full text-slate-700 hover:text-blue-600 hover:bg-slate-100 text-xs md:text-sm font-bold"
                >
                  <Link href="/login" className="flex items-center gap-1.5">
                    <LogIn className="w-4 h-4" />
                    <span>Đăng nhập</span>
                  </Link>
                </Button>
                <Button
                  asChild
                  className="rounded-full bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs md:text-sm px-5 shadow-xs transition-all"
                >
                  <Link href="/dashboard">
                    <span>Trải nghiệm ngay</span>
                    <ArrowRight className="w-3.5 h-3.5 ml-1" />
                  </Link>
                </Button>
              </>
            )}
          </div>
        </div>
      </header>

      {/* ========================================================= */}
      {/* 2. HERO SECTION                                           */}
      {/* ========================================================= */}
      <section className="relative pt-12 pb-20 md:pt-20 md:pb-32 overflow-hidden">
        {/* Soft Background Radial Glows */}
        <div className="absolute top-0 left-1/2 -translate-x-1/2 w-[1000px] h-[500px] bg-gradient-to-b from-blue-100/50 via-sky-50/30 to-transparent rounded-full blur-3xl pointer-events-none -z-10" />

        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center space-y-8">
          {/* Badge */}
          <div className="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-blue-50 border border-blue-200/80 text-blue-700 text-xs md:text-sm font-bold shadow-2xs">
            <Sparkles className="w-4 h-4 text-blue-600 animate-pulse" />
            <span>Nền tảng Tự Động Hóa Viết Bài SEO Đa Agent Số 1 Cho Phòng Khám</span>
          </div>

          {/* Headline */}
          <h1 className="text-4xl sm:text-5xl md:text-6xl lg:text-7xl font-black text-slate-900 tracking-tight leading-[1.15] max-w-5xl mx-auto">
            Đưa Website Lên <span className="text-blue-600">Top 1 Google</span> Với Cỗ Máy SEO Tự Động
          </h1>

          {/* Subtitle */}
          <p className="text-base sm:text-lg md:text-xl text-slate-600 max-w-3xl mx-auto font-medium leading-relaxed">
            AuraSEO phân tích đối thủ Top 10 SERP, tự động sinh dàn ý chuyên sâu, viết bài chuẩn xác 2.000+ từ, chấm điểm SEO On-Page 100 tiêu chí và xuất bản 1-click lên hệ thống WordPress.
          </p>

          {/* Buttons CTA */}
          <div className="flex flex-col sm:flex-row items-center justify-center gap-4 pt-4">
            <Button
              asChild
              size="lg"
              className="w-full sm:w-auto rounded-full bg-blue-600 hover:bg-blue-700 text-white font-extrabold text-base px-8 py-6 shadow-md shadow-blue-500/20 transition-all hover:scale-105"
            >
              <Link href="/dashboard" className="flex items-center gap-2">
                <span>Vào Khám Phá Dashboard</span>
                <ArrowRight className="w-5 h-5" />
              </Link>
            </Button>
            <Button
              asChild
              variant="outline"
              size="lg"
              className="w-full sm:w-auto rounded-full border-slate-300 bg-white hover:bg-slate-50 text-slate-800 font-bold text-base px-8 py-6 shadow-2xs"
            >
              <Link href="/login" className="flex items-center gap-2">
                <span>Đăng nhập tài khoản mẫu</span>
              </Link>
            </Button>
          </div>

          {/* Trust stats pill */}
          <div className="pt-8 flex flex-wrap items-center justify-center gap-6 sm:gap-12 text-xs md:text-sm font-semibold text-slate-500">
            <div className="flex items-center gap-2">
              <CheckCircle2 className="w-4 h-4 text-emerald-500" />
              <span>Chuẩn y khoa & Không mài từ</span>
            </div>
            <div className="flex items-center gap-2">
              <CheckCircle2 className="w-4 h-4 text-emerald-500" />
              <span>Điểm SEO On-Page trung bình &gt;90/100</span>
            </div>
            <div className="flex items-center gap-2">
              <CheckCircle2 className="w-4 h-4 text-emerald-500" />
              <span>Tích hợp sẵn WordPress & GSC / GA4</span>
            </div>
          </div>

          {/* Dashboard Preview Mockup Card */}
          <div className="mt-12 rounded-3xl bg-white border border-slate-200/80 p-3 sm:p-5 shadow-2xl relative max-w-5xl mx-auto">
            <div className="rounded-2xl border border-slate-100 bg-[#f8fafc] p-4 sm:p-6 text-left space-y-6">
              {/* Mini mock header */}
              <div className="flex items-center justify-between pb-4 border-b border-slate-200/70">
                <div className="flex items-center gap-3">
                  <div className="grid grid-cols-2 gap-1 p-1.5 rounded-xl bg-blue-50">
                    <span className="w-2 h-2 rounded-xs bg-blue-600" />
                    <span className="w-2 h-2 rounded-xs bg-sky-400" />
                    <span className="w-2 h-2 rounded-xs bg-indigo-500" />
                    <span className="w-2 h-2 rounded-xs bg-blue-700" />
                  </div>
                  <div>
                    <p className="text-sm font-bold text-slate-900 leading-none">AuraSEO Workspace</p>
                    <p className="text-[11px] font-semibold text-blue-600 mt-1">Dự án: Nha Khoa Thẩm Mỹ Smile Luxury</p>
                  </div>
                </div>
                <div className="flex items-center gap-2">
                  <span className="px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-bold border border-emerald-200">
                    500 Credits Active
                  </span>
                </div>
              </div>

              {/* Mini mock stats */}
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div className="rounded-2xl bg-white p-3.5 border border-slate-100 shadow-2xs">
                  <p className="text-[10px] font-bold uppercase text-slate-400">Từ khóa mục tiêu</p>
                  <p className="text-xl font-black text-slate-900 mt-1">12.100+</p>
                  <p className="text-[10px] text-blue-600 font-semibold mt-0.5">Bọc sứ & Veneer</p>
                </div>
                <div className="rounded-2xl bg-white p-3.5 border border-slate-100 shadow-2xs">
                  <p className="text-[10px] font-bold uppercase text-slate-400">Điểm SEO TB</p>
                  <p className="text-xl font-black text-emerald-600 mt-1">95/100</p>
                  <p className="text-[10px] text-slate-400 font-semibold mt-0.5">Chuẩn On-Page</p>
                </div>
                <div className="rounded-2xl bg-white p-3.5 border border-slate-100 shadow-2xs">
                  <p className="text-[10px] font-bold uppercase text-slate-400">Tăng trưởng Traffic</p>
                  <p className="text-xl font-black text-blue-600 mt-1">+350%</p>
                  <p className="text-[10px] text-emerald-600 font-semibold mt-0.5">Google Search</p>
                </div>
                <div className="rounded-2xl bg-white p-3.5 border border-slate-100 shadow-2xs">
                  <p className="text-[10px] font-bold uppercase text-slate-400">Tốc độ xuất bản</p>
                  <p className="text-xl font-black text-purple-600 mt-1">1-Click</p>
                  <p className="text-[10px] text-slate-400 font-semibold mt-0.5">Tự động hóa WordPress</p>
                </div>
              </div>

              {/* Sample article row */}
              <div className="rounded-2xl bg-white p-4 border border-slate-100 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                  <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                    <FileText className="w-5 h-5" />
                  </div>
                  <div>
                    <p className="text-xs sm:text-sm font-bold text-slate-900">
                      Bọc Răng Sứ Thẩm Mỹ Giá Bao Nhiêu? Bảng Giá Mới Nhất 2026
                    </p>
                    <p className="text-[11px] text-slate-500 font-medium">
                      2.450 từ • 5 ảnh WebP chuẩn y khoa • Tự động gắn Schema FAQ & Internal Link
                    </p>
                  </div>
                </div>
                <span className="inline-flex self-start sm:self-center px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold">
                  Đã đăng WordPress
                </span>
              </div>
            </div>
          </div>
        </div>
      </section>

      {/* ========================================================= */}
      {/* 3. CORE FEATURES SECTION                                  */}
      {/* ========================================================= */}
      <section id="features" className="py-20 bg-white border-y border-slate-200/80">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-16">
          <div className="text-center space-y-4 max-w-3xl mx-auto">
            <h2 className="text-xs md:text-sm font-extrabold uppercase tracking-widest text-blue-600">
              Công nghệ tiên phong
            </h2>
            <p className="text-3xl sm:text-4xl font-black text-slate-900 tracking-tight">
              Tất cả công cụ bạn cần để thống trị công cụ tìm kiếm
            </p>
            <p className="text-slate-600 font-medium">
              Không còn tốn hàng giờ viết tay hay thuê ngoài đắt đỏ. Hệ thống tự động hóa mọi khâu từ nghiên cứu đến lên top.
            </p>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            {/* Feature 1 */}
            <div className="rounded-3xl bg-[#f8fafc] border border-slate-100 p-8 space-y-4 hover:shadow-lg transition-all duration-300">
              <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-blue-50 text-blue-600 shadow-2xs">
                <Zap className="w-6 h-6" />
              </div>
              <h3 className="text-xl font-bold text-slate-900">Multi-Agent AI Engine</h3>
              <p className="text-sm text-slate-600 leading-relaxed font-medium">
                Chia nhỏ trách nhiệm thành các AI chuyên biệt: Outline Agent, Writing Agent, Image Agent và QA Reviewer. Bài viết tự nhiên, sâu sắc, không bị gượng gạo.
              </p>
            </div>

            {/* Feature 2 */}
            <div className="rounded-3xl bg-[#f8fafc] border border-slate-100 p-8 space-y-4 hover:shadow-lg transition-all duration-300">
              <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600 shadow-2xs">
                <Search className="w-6 h-6" />
              </div>
              <h3 className="text-xl font-bold text-slate-900">Phân tích Top 10 SERP</h3>
              <p className="text-sm text-slate-600 leading-relaxed font-medium">
                Cào và bóc tách cấu trúc nội dung của top 10 đối thủ đang dẫn đầu Google để tìm ra khoảng trống nội dung (Content Gap) và các từ khóa LSI bắt buộc.
              </p>
            </div>

            {/* Feature 3 */}
            <div className="rounded-3xl bg-[#f8fafc] border border-slate-100 p-8 space-y-4 hover:shadow-lg transition-all duration-300">
              <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-purple-50 text-purple-600 shadow-2xs">
                <Award className="w-6 h-6" />
              </div>
              <h3 className="text-xl font-bold text-slate-900">Bộ chấm điểm On-Page 100</h3>
              <p className="text-sm text-slate-600 leading-relaxed font-medium">
                Kiểm duyệt toàn diện: Mật độ từ khóa, thẻ Heading, độ dài, câu hỏi thường gặp FAQ Schema, bảng biểu so sánh và tính năng Auto-Fix SEO tự động.
              </p>
            </div>

            {/* Feature 4 */}
            <div className="rounded-3xl bg-[#f8fafc] border border-slate-100 p-8 space-y-4 hover:shadow-lg transition-all duration-300">
              <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-amber-50 text-amber-600 shadow-2xs">
                <Globe className="w-6 h-6" />
              </div>
              <h3 className="text-xl font-bold text-slate-900">Xuất bản 1-Click WordPress</h3>
              <p className="text-sm text-slate-600 leading-relaxed font-medium">
                Đồng bộ bài viết trực tiếp lên nhiều website WordPress cùng lúc. Tự động nén ảnh WebP &lt;150KB và gắn liên kết nội bộ SILO tự nhiên.
              </p>
            </div>

            {/* Feature 5 */}
            <div className="rounded-3xl bg-[#f8fafc] border border-slate-100 p-8 space-y-4 hover:shadow-lg transition-all duration-300">
              <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-sky-50 text-sky-600 shadow-2xs">
                <BotMessageSquare className="w-6 h-6" />
              </div>
              <h3 className="text-xl font-bold text-slate-900">Trợ lý AI Aura Chatbot</h3>
              <p className="text-sm text-slate-600 leading-relaxed font-medium">
                Trợ lý chuyên gia túc trực 24/7 giúp bạn lên kế hoạch nội dung theo tháng, viết lại đoạn văn và trả lời các thắc mắc chuyên môn ngay trong dashboard.
              </p>
            </div>

            {/* Feature 6 */}
            <div className="rounded-3xl bg-[#f8fafc] border border-slate-100 p-8 space-y-4 hover:shadow-lg transition-all duration-300">
              <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-50 text-rose-600 shadow-2xs">
                <TrendingUp className="w-6 h-6" />
              </div>
              <h3 className="text-xl font-bold text-slate-900">Rank Tracker & Analytics</h3>
              <p className="text-sm text-slate-600 leading-relaxed font-medium">
                Tích hợp Google Search Console & GA4. Theo dõi biến động vị trí từ khóa theo ngày và cảnh báo khi có biến động thuật toán Google.
              </p>
            </div>
          </div>
        </div>
      </section>

      {/* ========================================================= */}
      {/* 4. DENTAL CLINIC CASE STUDY (NHA KHOA SMILE LUXURY)       */}
      {/* ========================================================= */}
      <section id="nha-khoa" className="py-20 bg-[#f0f4f9]">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div className="rounded-3xl bg-gradient-to-br from-blue-600 to-indigo-700 text-white p-8 md:p-14 shadow-xl space-y-8 relative overflow-hidden">
            <div className="max-w-2xl space-y-4 relative z-10">
              <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/20 text-xs font-bold uppercase tracking-wider backdrop-blur-xs">
                Dự án mẫu thực tế
              </span>
              <h2 className="text-3xl md:text-4xl font-black tracking-tight">
                Giải Pháp SEO Đột Phá Cho Phòng Khám Nha Khoa
              </h2>
              <p className="text-blue-100 text-sm md:text-base font-medium leading-relaxed">
                Hệ sinh thái AuraSEO được huấn luyện chuyên sâu cho ngành nha khoa thẩm mỹ: Bọc răng sứ, dán sứ Veneer, niềng răng trong suốt Invisalign, cấy ghép Implant... Bài viết tuân thủ nghiêm ngặt quy chuẩn y khoa và xây dựng lòng tin tuyệt đối với bệnh nhân.
              </p>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-6 relative z-10 pt-4">
              <div className="rounded-2xl bg-white/10 p-5 backdrop-blur-xs border border-white/20">
                <p className="text-3xl font-black text-white">+350%</p>
                <p className="text-xs font-bold text-blue-200 mt-1">Lượng khách tìm kiếm tự nhiên</p>
              </div>
              <div className="rounded-2xl bg-white/10 p-5 backdrop-blur-xs border border-white/20">
                <p className="text-3xl font-black text-white">95/100</p>
                <p className="text-xs font-bold text-blue-200 mt-1">Điểm On-Page trung bình</p>
              </div>
              <div className="rounded-2xl bg-white/10 p-5 backdrop-blur-xs border border-white/20">
                <p className="text-3xl font-black text-white">100%</p>
                <p className="text-xs font-bold text-blue-200 mt-1">Chuẩn bảo mật dữ liệu y khoa</p>
              </div>
            </div>

            <div className="pt-4 relative z-10">
              <Button
                asChild
                size="lg"
                className="rounded-full bg-white text-blue-700 hover:bg-blue-50 font-extrabold text-sm px-8 shadow-sm"
              >
                <Link href="/dashboard">
                  <span>Trải nghiệm ngay với Demo Nha Khoa</span>
                  <ArrowRight className="w-4 h-4 ml-1.5" />
                </Link>
              </Button>
            </div>
          </div>
        </div>
      </section>

      {/* ========================================================= */}
      {/* 5. PRICING PLANS SECTION                                  */}
      {/* ========================================================= */}
      <section id="pricing" className="py-20 bg-white border-t border-slate-200/80">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-16">
          <div className="text-center space-y-4 max-w-3xl mx-auto">
            <h2 className="text-xs md:text-sm font-extrabold uppercase tracking-widest text-blue-600">
              Chi phí tối ưu
            </h2>
            <p className="text-3xl sm:text-4xl font-black text-slate-900 tracking-tight">
              Bảng giá linh hoạt theo quy mô dự án
            </p>
            <p className="text-slate-600 font-medium">
              Tiết kiệm đến 90% chi phí so với việc thuê phòng marketing hay cộng tác viên viết bài.
            </p>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
            {/* Free Plan */}
            <div className="rounded-3xl bg-[#f8fafc] border border-slate-200 p-8 space-y-6 flex flex-col justify-between">
              <div className="space-y-4">
                <p className="text-lg font-bold text-slate-800">Gói Trải Nghiệm</p>
                <p className="text-3xl font-black text-slate-900">0 đ <span className="text-xs font-semibold text-slate-400">/ mãi mãi</span></p>
                <p className="text-xs text-slate-500 font-medium">Dành cho cá nhân muốn trải nghiệm sức mạnh của AI SEO.</p>
                <div className="space-y-3 pt-4 border-t border-slate-200 text-xs font-semibold text-slate-700">
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                    <span>5 bài viết mỗi ngày (100 credits/24h)</span>
                  </div>
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                    <span>1 Website WordPress</span>
                  </div>
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                    <span>SERP research cơ bản</span>
                  </div>
                </div>
              </div>
              <Button asChild variant="outline" className="w-full rounded-2xl border-slate-300 font-bold">
                <Link href="/login">Bắt đầu miễn phí</Link>
              </Button>
            </div>

            {/* Basic Plan (Popular) */}
            <div className="rounded-3xl bg-white border-2 border-blue-600 p-8 space-y-6 flex flex-col justify-between shadow-xl relative">
              <div className="absolute -top-3 left-1/2 -translate-x-1/2 px-4 py-1 rounded-full bg-blue-600 text-white text-[11px] font-bold uppercase tracking-wider">
                Phổ biến nhất
              </div>
              <div className="space-y-4">
                <p className="text-lg font-bold text-slate-800">Gói Chuyên Nghiệp</p>
                <p className="text-3xl font-black text-blue-600">450.000 đ <span className="text-xs font-semibold text-slate-400">/ tháng</span></p>
                <p className="text-xs text-slate-500 font-medium">Lý tưởng cho phòng khám và website đang đẩy mạnh SEO.</p>
                <div className="space-y-3 pt-4 border-t border-slate-100 text-xs font-semibold text-slate-700">
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                    <span>100 bài viết SEO/tháng (2.000 credits)</span>
                  </div>
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                    <span>Phân tích Top 10 SERP đối thủ</span>
                  </div>
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                    <span>Tự động tạo ảnh WebP & Internal links</span>
                  </div>
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                    <span>Trợ lý AI Aura Chatbot không giới hạn</span>
                  </div>
                </div>
              </div>
              <Button asChild className="w-full rounded-2xl bg-blue-600 hover:bg-blue-700 text-white font-bold shadow-xs">
                <Link href="/login">Đăng ký ngay</Link>
              </Button>
            </div>

            {/* Agency Plan */}
            <div className="rounded-3xl bg-[#f8fafc] border border-slate-200 p-8 space-y-6 flex flex-col justify-between">
              <div className="space-y-4">
                <p className="text-lg font-bold text-slate-800">Gói Doanh Nghiệp / Agency</p>
                <p className="text-3xl font-black text-slate-900">1.500.000 đ <span className="text-xs font-semibold text-slate-400">/ tháng</span></p>
                <p className="text-xs text-slate-500 font-medium">Dành cho chuỗi phòng khám và agency quản lý nhiều site.</p>
                <div className="space-y-3 pt-4 border-t border-slate-200 text-xs font-semibold text-slate-700">
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                    <span>500 bài viết SEO/tháng (10.000 credits)</span>
                  </div>
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                    <span>Không giới hạn website WordPress</span>
                  </div>
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                    <span>Hàng đợi ưu tiên cao nhất (Priority Queue)</span>
                  </div>
                  <div className="flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                    <span>Hỗ trợ kỹ thuật 1-1 chuyên sâu</span>
                  </div>
                </div>
              </div>
              <Button asChild variant="outline" className="w-full rounded-2xl border-slate-300 font-bold">
                <Link href="/login">Liên hệ tư vấn</Link>
              </Button>
            </div>
          </div>
        </div>
      </section>

      {/* ========================================================= */}
      {/* 6. FOOTER                                                 */}
      {/* ========================================================= */}
      <footer className="bg-slate-900 text-slate-400 py-12 border-t border-slate-800 text-xs">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-6">
          <div className="flex items-center gap-3">
            <div className="grid grid-cols-2 gap-1 p-1.5 rounded-xl bg-blue-600/30">
              <span className="w-2 h-2 rounded-xs bg-blue-500" />
              <span className="w-2 h-2 rounded-xs bg-sky-400" />
              <span className="w-2 h-2 rounded-xs bg-indigo-400" />
              <span className="w-2 h-2 rounded-xs bg-blue-600" />
            </div>
            <span className="text-base font-bold text-white">AuraSEO</span>
          </div>

          <p className="text-center sm:text-left">
            © 2026 AuraSEO Multi-Agent Platform. Nền tảng tự động hóa nội dung & tối ưu SEO thông minh.
          </p>

          <div className="flex items-center gap-4 text-slate-400">
            <Link href="/login" className="hover:text-white transition-colors">
              Đăng nhập
            </Link>
            <span>•</span>
            <Link href="/dashboard" className="hover:text-white transition-colors">
              Dashboard
            </Link>
          </div>
        </div>
      </footer>
    </div>
  );
}
