DROP DATABASE IF EXISTS car_rental_db;
CREATE DATABASE car_rental_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE car_rental_db;

-- 1. جدول الفروع / المكاتب
CREATE TABLE offices (
    office_id INT AUTO_INCREMENT PRIMARY KEY,
    office_name VARCHAR(100) NOT NULL,
    city VARCHAR(100) NOT NULL,
    address VARCHAR(255) NOT NULL,
    phone VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

-- 2. جدول العملاء
CREATE TABLE customers (
    customer_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    phone VARCHAR(30) NOT NULL,
    national_id VARCHAR(40) NOT NULL UNIQUE,
    driver_license_no VARCHAR(50) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. جدول السيارات
CREATE TABLE cars (
    car_id INT AUTO_INCREMENT PRIMARY KEY,
    office_id INT NOT NULL,
    brand VARCHAR(60) NOT NULL,
    model VARCHAR(60) NOT NULL,
    manufacture_year INT NOT NULL,
    plate_id VARCHAR(30) NOT NULL UNIQUE,
    color VARCHAR(30) NOT NULL,
    transmission ENUM('Automatic', 'Manual') NOT NULL DEFAULT 'Automatic',
    seats INT NOT NULL DEFAULT 5,
    daily_rate DECIMAL(10, 2) NOT NULL,
    car_status ENUM('Available', 'Rented', 'Out of Service') NOT NULL DEFAULT 'Available',
    CONSTRAINT fk_cars_office FOREIGN KEY (office_id) REFERENCES offices(office_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 4. جدول الحجوزات ودورة التأجير
CREATE TABLE reservations (
    reservation_id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    car_id INT NOT NULL,
    pickup_office_id INT NOT NULL,
    return_office_id INT NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    actual_pickup_at DATETIME NULL,
    actual_return_at DATETIME NULL,
    reservation_status ENUM('Reserved', 'Picked Up', 'Returned', 'Cancelled') NOT NULL DEFAULT 'Reserved',
    total_amount DECIMAL(10, 2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_res_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_res_car FOREIGN KEY (car_id) REFERENCES cars(car_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_res_pickup_office FOREIGN KEY (pickup_office_id) REFERENCES offices(office_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_res_return_office FOREIGN KEY (return_office_id) REFERENCES offices(office_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 5. جدول المدفوعات
CREATE TABLE payments (
    payment_id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    payment_date DATE NOT NULL,
    payment_method ENUM('Cash', 'Card', 'Bank Transfer', 'Online') NOT NULL DEFAULT 'Card',
    payment_status ENUM('Paid', 'Pending', 'Refunded') NOT NULL DEFAULT 'Paid',
    CONSTRAINT fk_pay_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(reservation_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- ==========================================
-- بيانات تجريبية كافية للاختبار والديمو
-- ==========================================

INSERT INTO offices (office_name, city, address, phone) VALUES
('Smouha Branch', 'Alexandria', '14 Victor Emanuel Sq, Smouha', '034201100'),
('Nasr City Branch', 'Cairo', '28 Abbas El-Akkad St, Nasr City', '0222704400'),
('Borg El Arab Airport', 'Alexandria', 'Terminal 1 Arrivals Hall', '034512299');

INSERT INTO customers (full_name, email, phone, national_id, driver_license_no) VALUES
('Youssef Barakat', 'youssef@example.com', '01011112222', '30611110200111', 'DL-90011'),
('Omar Hassan', 'omar.h@example.com', '01022223333', '30504120200222', 'DL-90022'),
('Khaled Mahmoud', 'khaled.m@example.com', '01033334444', '30409190200333', 'DL-90033'),
('Yassin Ali', 'yassin.a@example.com', '01044445555', '30512050200444', 'DL-90044');

INSERT INTO cars (office_id, brand, model, manufacture_year, plate_id, color, transmission, seats, daily_rate, car_status) VALUES
(1, 'Toyota', 'Corolla', 2024, 'س ا ب 1234', 'Silver', 'Automatic', 5, 1400.00, 'Rented'),
(1, 'Hyundai', 'Tucson', 2025, 'س ج د 5678', 'Black', 'Automatic', 5, 2300.00, 'Available'),
(2, 'Kia', 'Sportage', 2023, 'ق هـ و 9012', 'White', 'Automatic', 5, 2100.00, 'Rented'),
(2, 'Nissan', 'Sunny', 2024, 'ق ز ح 3456', 'Gray', 'Automatic', 5, 950.00, 'Available'),
(3, 'BMW', '320i', 2024, 'س ط ي 7890', 'Blue', 'Automatic', 5, 3800.00, 'Out of Service');

INSERT INTO reservations (customer_id, car_id, pickup_office_id, return_office_id, start_date, end_date, actual_pickup_at, actual_return_at, reservation_status, total_amount) VALUES
(1, 1, 1, 1, '2026-12-15', '2026-12-20', '2026-12-15 10:00:00', NULL, 'Picked Up', 7000.00),
(2, 3, 2, 1, '2026-12-16', '2026-12-19', '2026-12-16 12:30:00', NULL, 'Picked Up', 6300.00),
(3, 4, 2, 2, '2026-12-05', '2026-12-08', '2026-12-05 09:00:00', '2026-12-08 09:30:00', 'Returned', 2850.00),
(1, 2, 1, 1, '2026-12-22', '2026-12-25', NULL, NULL, 'Reserved', 6900.00);

INSERT INTO payments (reservation_id, amount, payment_date, payment_method, payment_status) VALUES
(1, 3500.00, '2026-12-15', 'Card', 'Paid'),
(1, 3500.00, '2026-12-17', 'Cash', 'Paid'),
(2, 6300.00, '2026-12-16', 'Online', 'Paid'),
(3, 2850.00, '2026-12-08', 'Card', 'Paid'),
(4, 2000.00, '2026-12-17', 'Card', 'Paid');