CREATE DATABASE IF NOT EXISTS cinema CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cinema;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(150) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE cinemas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    address VARCHAR(255) NOT NULL,
    phone VARCHAR(50) NULL
) ENGINE=InnoDB;

CREATE TABLE hall_layouts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    seats_table_name VARCHAR(64) NOT NULL,
    polygon_coords TEXT NULL
) ENGINE=InnoDB;

CREATE TABLE halls (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cinema_id INT NOT NULL,
    hall_number INT NOT NULL,
    layout_id INT NOT NULL,
    FOREIGN KEY (cinema_id) REFERENCES cinemas(id) ON DELETE CASCADE,
    FOREIGN KEY (layout_id) REFERENCES hall_layouts(id)
) ENGINE=InnoDB;

CREATE TABLE releases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    original_title VARCHAR(255) NULL,
    age_rating VARCHAR(10) NULL,
    duration_minutes INT NOT NULL,
    language VARCHAR(50) NULL,
    description TEXT NULL,
    release_year INT NULL,
    poster_url VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE countries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE distributors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE formats (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE genres (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE actors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(200) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE directors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(200) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE release_countries (
    release_id INT NOT NULL,
    country_id INT NOT NULL,
    PRIMARY KEY (release_id, country_id),
    FOREIGN KEY (release_id) REFERENCES releases(id) ON DELETE CASCADE,
    FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE release_distributors (
    release_id INT NOT NULL,
    distributor_id INT NOT NULL,
    PRIMARY KEY (release_id, distributor_id),
    FOREIGN KEY (release_id) REFERENCES releases(id) ON DELETE CASCADE,
    FOREIGN KEY (distributor_id) REFERENCES distributors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE release_formats (
    release_id INT NOT NULL,
    format_id INT NOT NULL,
    PRIMARY KEY (release_id, format_id),
    FOREIGN KEY (release_id) REFERENCES releases(id) ON DELETE CASCADE,
    FOREIGN KEY (format_id) REFERENCES formats(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE release_genres (
    release_id INT NOT NULL,
    genre_id INT NOT NULL,
    PRIMARY KEY (release_id, genre_id),
    FOREIGN KEY (release_id) REFERENCES releases(id) ON DELETE CASCADE,
    FOREIGN KEY (genre_id) REFERENCES genres(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE release_actors (
    release_id INT NOT NULL,
    actor_id INT NOT NULL,
    PRIMARY KEY (release_id, actor_id),
    FOREIGN KEY (release_id) REFERENCES releases(id) ON DELETE CASCADE,
    FOREIGN KEY (actor_id) REFERENCES actors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE release_directors (
    release_id INT NOT NULL,
    director_id INT NOT NULL,
    PRIMARY KEY (release_id, director_id),
    FOREIGN KEY (release_id) REFERENCES releases(id) ON DELETE CASCADE,
    FOREIGN KEY (director_id) REFERENCES directors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    release_id INT NOT NULL,
    hall_id INT NOT NULL,
    format_id INT NOT NULL,
    start_time DATETIME NOT NULL,
    FOREIGN KEY (release_id) REFERENCES releases(id) ON DELETE CASCADE,
    FOREIGN KEY (hall_id) REFERENCES halls(id) ON DELETE CASCADE,
    FOREIGN KEY (format_id) REFERENCES formats(id)
) ENGINE=InnoDB;

CREATE TABLE session_formats (
    session_id INT NOT NULL,
    format_id INT NOT NULL,
    PRIMARY KEY (session_id, format_id),
    FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (format_id) REFERENCES formats(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE price_policies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    price_type_1 DECIMAL(10, 2) NOT NULL,
    price_type_2 DECIMAL(10, 2) NOT NULL,
    price_type_3 DECIMAL(10, 2) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE session_policies (
    session_id INT NOT NULL,
    policy_id INT NOT NULL,
    PRIMARY KEY (session_id, policy_id),
    FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (policy_id) REFERENCES price_policies(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_code VARCHAR(32) NOT NULL,
    user_id INT NULL,
    buyer_email VARCHAR(255) NOT NULL,
    session_id INT NOT NULL,
    seat_id VARCHAR(15) NOT NULL,
    seat_type INT NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    purchased_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_session_seat (session_id, seat_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE hall_layout_1 (
    seat_id VARCHAR(15) PRIMARY KEY,
    seat_type INT NOT NULL,
    coord_x INT NOT NULL,
    coord_y INT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE hall_layout_2 (
    seat_id VARCHAR(15) PRIMARY KEY,
    seat_type INT NOT NULL,
    coord_x INT NOT NULL,
    coord_y INT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE hall_layout_3 (
    seat_id VARCHAR(15) PRIMARY KEY,
    seat_type INT NOT NULL,
    coord_x INT NOT NULL,
    coord_y INT NOT NULL
) ENGINE=InnoDB;
