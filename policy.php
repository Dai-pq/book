<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Quy Định Mượn Sách & Hạng Uy Tín - Book Share';
$settings = getAppSettings($conn);
$lateFeePerDay = (float)($settings['late_fee_per_day'] ?? 5000);

include 'includes/header.php';
?>

<div class="container" style="margin-top: 40px;">
    <div style="text-align: center; max-width: 720px; margin: 0 auto 40px;">
        <h1 class="text-gradient" style="font-size: 2.3rem; margin-bottom: 12px;">Quy Định Mượn Sách & Hạng Uy Tín</h1>
        <p class="text-muted">Minh bạch phí thuê, tỷ lệ đặt cọc và quyền lợi thành viên nhằm xây dựng cộng đồng chia sẻ sách văn minh.</p>
    </div>

    <section id="tiers" class="glass-card" style="padding: 32px; margin-bottom: 28px; background: #fff;">
        <h2 style="margin-bottom: 8px;">🏆 1. Phân hạng Thành viên & Tỷ lệ Tiền cọc</h2>
        <p class="text-muted" style="margin-bottom: 20px;">Thành viên mới đăng ký nhận ngay <strong>70 điểm uy tín</strong> (thang điểm 0–100).</p>

        <div class="tier-grid">
            <div class="tier-card" style="border-top: 4px solid #10b981;">
                <span class="badge badge-gold">80 – 100 điểm</span>
                <h3 style="margin: 12px 0 8px;">Hạng Vàng</h3>
                <ul style="padding-left: 18px; color: var(--text-muted); font-size: 0.92rem; line-height: 1.8;">
                    <li>Đặt cọc chỉ <strong>15%</strong> giá trị gốc</li>
                    <li>Được mượn <strong>Sách Mới & Sách Cũ</strong></li>
                    <li>Mượn tối đa <strong>5 cuốn / đơn</strong></li>
                </ul>
            </div>
            <div class="tier-card" style="border-top: 4px solid #3b82f6;">
                <span class="badge badge-silver">70 – 79 điểm</span>
                <h3 style="margin: 12px 0 8px;">Hạng Bạc</h3>
                <ul style="padding-left: 18px; color: var(--text-muted); font-size: 0.92rem; line-height: 1.8;">
                    <li>Đặt cọc <strong>40%</strong> giá trị gốc</li>
                    <li>Mượn <strong>Sách Cũ (-20% phí thuê)</strong></li>
                    <li>Mượn tối đa <strong>3 cuốn / đơn</strong></li>
                </ul>
            </div>
            <div class="tier-card" style="border-top: 4px solid #f59e0b;">
                <span class="badge badge-bronze">50 – 69 điểm</span>
                <h3 style="margin: 12px 0 8px;">Hạng Đồng</h3>
                <ul style="padding-left: 18px; color: var(--text-muted); font-size: 0.92rem; line-height: 1.8;">
                    <li>Đặt cọc <strong>100%</strong> giá trị gốc</li>
                    <li>Mượn <strong>Sách Cũ (-20% phí thuê)</strong></li>
                    <li>Mượn tối đa <strong>2 cuốn / đơn</strong></li>
                </ul>
            </div>
            <div class="tier-card" style="border-top: 4px solid #ef4444;">
                <span class="badge badge-blocked">&lt; 50 điểm</span>
                <h3 style="margin: 12px 0 8px;">Tạm hạn chế</h3>
                <ul style="padding-left: 18px; color: var(--text-muted); font-size: 0.92rem; line-height: 1.8;">
                    <li>Tạm khóa tính năng đặt mượn mới</li>
                    <li>Liên hệ Admin để hoàn tất các đơn quá hạn</li>
                </ul>
            </div>
        </div>
    </section>

    <section id="rules" class="glass-card" style="padding: 32px; margin-bottom: 28px; background: #fff;">
        <h2 style="margin-bottom: 16px;">📖 2. Quy tắc Cộng / Trừ điểm & Thời hạn mượn</h2>
        <ul style="padding-left: 20px; line-height: 2; color: var(--text-main);">
            <li>Thời hạn mượn từ <strong>1 đến 30 ngày</strong> cho mỗi đơn hàng; không mượn trùng cùng một cuốn sách trong khoảng thời gian chồng chéo.</li>
            <li><strong>Trả sách nguyên vẹn, đúng hạn:</strong> Nhận ngay <strong style="color: #059669;">+2 điểm uy tín</strong> và hoàn 100% tiền cọc.</li>
            <li><strong>Trả sách quá hạn:</strong> Trừ <strong style="color: #dc2626;">-10 điểm uy tín</strong> và tính phí trễ hạn <strong><?php echo formatMoney($lateFeePerDay); ?>/ngày</strong>.</li>
            <li><strong>Làm hư hại nhẹ sách:</strong> Trừ <strong style="color: #dc2626;">-5 điểm uy tín</strong> và trừ phí khắc phục tương ứng từ tiền cọc.</li>
            <li><strong>Làm mất sách:</strong> Trừ <strong style="color: #dc2626;">-20 điểm uy tín</strong> và bồi thường 100% giá trị gốc của sách.</li>
        </ul>
    </section>

    <div class="checkout-grid" style="grid-template-columns: 1fr 1fr; gap: 28px; margin-top: 0;">
        <section id="payment" class="glass-card" style="padding: 32px; background: #fff;">
            <h2 style="margin-bottom: 14px;">💳 3. Hướng dẫn Thanh toán VietQR</h2>
            <p class="text-muted" style="line-height: 1.8;">
                Sau khi đặt mượn, vào <strong>Trang cá nhân → Chi tiết đơn hàng</strong> để mở mã VietQR tự động điền sẵn số tiền và nội dung chuyển khoản. Sau khi Admin xác nhận đã nhận cọc, đơn hàng sẽ chuyển sang trạng thái <strong>Đang mượn</strong>.
            </p>
        </section>

        <section id="faq" class="glass-card" style="padding: 32px; background: #fff;">
            <h2 id="penalty" style="margin-bottom: 14px;">❓ 4. Câu hỏi thường gặp</h2>
            <p class="text-muted" style="line-height: 1.8;">
                <strong>Tôi có thể tự hủy đơn không?</strong> Có, bạn có thể tự hủy trực tiếp trong trang cá nhân khi đơn vẫn ở trạng thái <em>Chờ xác nhận</em>.<br>
                <strong>Khi nào tôi được đánh giá sách?</strong> Thành viên đã hoặc đang mượn cuốn sách đó có thể gửi đánh giá 1–5 sao để đảm bảo nhận xét chân thực.
            </p>
        </section>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
