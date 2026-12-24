-- Book Share System - Full Database Schema & Seed Data
-- Engine: MySQL / MariaDB (XAMPP)
-- Charset: utf8mb4

CREATE DATABASE IF NOT EXISTS book_sharing_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE book_sharing_db;

CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    full_name VARCHAR(255) DEFAULT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    address TEXT DEFAULT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    reputation_points INT NOT NULL DEFAULT 70,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS books (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    author VARCHAR(255) NOT NULL,
    category_id INT NOT NULL,
    rental_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    book_value DECIMAL(10,2) NOT NULL DEFAULT 0,
    stock_new INT NOT NULL DEFAULT 0,
    available_new INT NOT NULL DEFAULT 0,
    stock_old INT NOT NULL DEFAULT 0,
    available_old INT NOT NULL DEFAULT 0,
    description TEXT,
    cover_image VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_books_category (category_id),
    INDEX idx_books_title (title),
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    customer_name VARCHAR(255) NOT NULL,
    customer_phone VARCHAR(20) NOT NULL,
    customer_email VARCHAR(255) NOT NULL,
    customer_address TEXT NOT NULL,
    pickup_date DATE NOT NULL,
    due_date DATE NOT NULL,
    returned_at DATETIME DEFAULT NULL,
    return_condition ENUM('intact', 'minor_damage', 'lost') DEFAULT 'intact',
    late_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
    damage_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
    refund_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    return_note TEXT DEFAULT NULL,
    total_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    total_deposit DECIMAL(10,2) NOT NULL DEFAULT 0,
    deposit_paid TINYINT(1) NOT NULL DEFAULT 0,
    full_paid TINYINT(1) NOT NULL DEFAULT 0,
    rewarded TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('pending', 'confirmed', 'borrowing', 'returned', 'overdue', 'cancelled') NOT NULL DEFAULT 'pending',
    order_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_orders_user (user_id),
    INDEX idx_orders_status (status),
    INDEX idx_orders_dates (pickup_date, due_date),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    book_id INT NOT NULL,
    book_condition ENUM('new', 'old') NOT NULL DEFAULT 'new',
    price_per_day DECIMAL(10,2) NOT NULL DEFAULT 0,
    deposit_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    INDEX idx_order_items_order (order_id),
    INDEX idx_order_items_book (book_id),
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    book_id INT NOT NULL,
    user_id INT NOT NULL,
    rating TINYINT NOT NULL,
    comment TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_reviews_book_user (book_id, user_id),
    FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wishlists (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    book_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wishlists_user_book (user_id, book_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reputation_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    order_id INT DEFAULT NULL,
    delta INT NOT NULL,
    new_points INT NOT NULL,
    reason VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rep_logs_user (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info', 'success', 'warning', 'error') NOT NULL DEFAULT 'info',
    link VARCHAR(255) DEFAULT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notif_user_read (user_id, is_read),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(50) NOT NULL UNIQUE,
    setting_value TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default Settings
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('bank_bin', '970436'),
('bank_account', '123456789'),
('bank_name', 'NGUYEN VAN A'),
('late_fee_per_day', '5000');

-- Sample Categories
INSERT IGNORE INTO categories (id, name) VALUES
(1, 'Kỹ năng sống'),
(2, 'Tiểu thuyết'),
(3, 'Khoa học viễn tưởng'),
(4, 'Trinh thám'),
(5, 'Kinh tế - Tài chính'),
(6, 'Tâm lý học');

-- Sample Accounts (password: 123456)
INSERT IGNORE INTO users (id, username, email, full_name, phone, address, password, role, reputation_points) VALUES
(1, 'admin', 'admin@bookshare.local', 'Quản Trị Viên', '0888663632', '123 Vạn Xuân, Hà Nội', '$2y$10$EmrWGUloNFqsQqBVvfLy7.z7alTGLUIml19QpQ52z/8IrJC5nqnEK', 'admin', 100),
(2, 'user', 'user@bookshare.local', 'Nguyễn Minh Anh', '0912345678', '45 Cầu Giấy, Hà Nội', '$2y$10$EmrWGUloNFqsQqBVvfLy7.z7alTGLUIml19QpQ52z/8IrJC5nqnEK', 'user', 85);

-- Sample Books
INSERT IGNORE INTO books (id, title, author, category_id, rental_price, book_value, stock_new, available_new, stock_old, available_old, description, cover_image) VALUES
(1, 'Đắc Nhân Tâm', 'Dale Carnegie', 1, 5000, 86000, 5, 5, 3, 3, 'Cuốn sách kinh điển về nghệ thuật giao tiếp, ứng xử và thu phục lòng người trong cuộc sống lẫn công việc.', 'dac_nhan_tam.jpg'),
(2, 'Nhà Giả Kim', 'Paulo Coelho', 2, 5000, 79000, 4, 4, 2, 2, 'Hành trình theo đuổi vận mệnh và lắng nghe tiếng gọi con tim của chàng chăn cừu Santiago qua sa mạc rộng lớn.', 'nha_gia_kim.jpg'),
(3, 'Cha Giàu Cha Nghèo', 'Robert T. Kiyosaki', 5, 6000, 125000, 3, 3, 2, 2, 'Những bài học tài chính cá nhân, tư duy đầu tư và quản lý dòng tiền giúp thay đổi nhận thức về tiền bạc.', 'cha_giau_cha_ngheo.jpg'),
(4, 'Dune - Xứ Cát', 'Frank Herbert', 3, 8000, 220000, 3, 3, 1, 1, 'Siêu phẩm khoa học viễn tưởng lấy bối cảnh hành tinh sa mạc Arrakis nơi tranh giành hương liệu quý giá nhất vũ trụ.', 'dune.jpg'),
(5, 'Hai Số Phận', 'Jeffrey Archer', 2, 6000, 145000, 4, 4, 2, 2, 'Câu chuyện kịch tính về cuộc đời hai con người sinh cùng ngày ở hai thế giới đối lập nhau.', 'hai_so_phan.jpg'),
(6, 'Người Về Từ Sao Hỏa', 'Andy Weir', 3, 6000, 130000, 3, 3, 2, 2, 'Cuộc chiến sinh tồn đầy trí tuệ, khoa học và hài hước của phi hành gia Mark Watney bị bỏ lại trên sao Hỏa.', 'nguoi_ve_tu_sao_hoa.jpg'),
(7, 'Sherlock Holmes Toàn Tập', 'Arthur Conan Doyle', 4, 7000, 180000, 3, 3, 2, 2, 'Tuyển tập những vụ án ly kỳ, suy luận sắc bén nhất của thám tử lừng danh Sherlock Holmes và bác sĩ Watson.', 'sherlock.jpg'),
(8, 'Sự Im Lặng Của Bầy Cừu', 'Thomas Harris', 4, 6000, 115000, 2, 2, 2, 2, 'Tác phẩm trinh thám tâm lý kinh điển về cuộc đấu trí giữa thực tập sinh FBI Clarice Starling và tiến sĩ Hannibal Lecter.', 'su_im_lang.jpg'),
(9, 'Tuổi Trẻ Đáng Giá Bao Nhiêu', 'Rosie Nguyễn', 1, 4000, 80000, 5, 5, 3, 3, 'Cuốn sách truyền cảm hứng học tập, trải nghiệm, đi và khám phá bản thân dành cho người trẻ Việt Nam.', 'tuoi_tre.jpg'),
(10, 'Tư Duy Nhanh Và Chậm', 'Daniel Kahneman', 6, 7000, 195000, 3, 3, 2, 2, 'Khám phá hai hệ thống tư duy chi phối cách con người đánh giá, nhận thức và ra quyết định mỗi ngày.', 'tu_duy_nhanh_cham.jpg');

