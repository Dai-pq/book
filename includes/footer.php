    </main>
    <footer class="footer">
        <div class="container">
            <div class="footer-grid">
                <div class="footer-col">
                    <h3>Về BOOK SHARE</h3>
                    <p class="text-muted">Nền tảng chia sẻ tri thức cộng đồng. Kết nối những người yêu sách, chia sẻ đam mê và lan tỏa văn hóa đọc trên toàn quốc.</p>
                </div>
                <div class="footer-col">
                    <h3>Liên Kết Nhanh</h3>
                    <ul>
                        <li><a href="index.php">Trang chủ</a></li>
                        <li><a href="search.php">Tìm kiếm sách</a></li>
                        <li><a href="auth/register.php">Đăng ký thành viên</a></li>
                        <li><a href="policy.php#rules">Quy định mượn sách</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <h3>Hỗ Trợ Khách Hàng</h3>
                    <ul>
                        <li><a href="policy.php#tiers">Hạng thành viên & Tiền cọc</a></li>
                        <li><a href="policy.php#payment">Hướng dẫn thanh toán VietQR</a></li>
                        <li><a href="policy.php#faq">Câu hỏi thường gặp</a></li>
                        <li><a href="policy.php#penalty">Chính sách quá hạn & Bồi thường</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <h3>Liên Hệ</h3>
                    <ul>
                        <li style="color: var(--text-muted);">📍 123 Vạn Xuân, Hà Nội</li>
                        <li style="color: var(--text-muted);">📞 (+84) 8886.63632</li>
                        <li style="color: var(--text-muted);">✉️ nhathuy.661.61@gmail.com</li>
                    </ul>
                </div>
            </div>
            <div class="footer-bottom">
                <p>&copy; <?php echo date('Y'); ?> Hệ thống Chia sẻ Sách Vật Lý — Book Share. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <button type="button" id="backToTopBtn" class="back-to-top" aria-label="Lên đầu trang" title="Lên đầu trang">↑</button>
    <script src="assets/js/main.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/main.js'); ?>"></script>
</body>
</html>
