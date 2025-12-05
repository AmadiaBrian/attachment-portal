CREATE DATABASE sony_attachment;
USE sony_attachment;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    email VARCHAR(100) UNIQUE,
    password VARCHAR(255),
    institution VARCHAR(255),
    phone VARCHAR(20),
    passport VARCHAR(255),
    role ENUM('applicant', 'admin') DEFAULT 'applicant',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    course VARCHAR(255),
    department VARCHAR(255),
    start_date DATE,
    end_date DATE,
    message TEXT,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE `messages` (
  `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `status` enum('unread','read') DEFAULT 'unread',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE general_forms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255),
    file_path VARCHAR(255),
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);



CREATE TABLE supervisors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    department ENUM(
        'Agriculture Services',
        'Manufacturing',
        'Finance',
        'Human Resources',
        'Procurement',
        'Marketing and Business Development',
        'Information and Communication Technology (ICT)',
        'Company Secretary / Legal Services',
        'Quality Assurance',
        'Audit',
        'Planning and Strategy',
        'Corporate Affairs & Communication',
        'Other'
    ) NOT NULL,
    course ENUM(
        'Agriculture (General)',
        'Agronomy & Soil Science',
        'Agriculture Economics',
        'Agribusiness Management',
        'Agriculture Extension and Education',
        'Horticulture',
        'Mechanical Engineering',
        'Chemical Engineering',
        'Civil Engineering',
        'Electrical Engineering',
        'Environmental Engineering',
        'Sugar Technology',
        'Building Technology / Construction Management',
        'Accounting / Finance',
        'Economics',
        'Insurance / Actuarial Studies',
        'Human Resource Management',
        'Business Administration',
        'Procurement',
        'Logistics & Supply Chain Management',
        'Project Management',
        'Marketing & Business Development',
        'Strategic Planning',
        'Computer Science',
        'Information Technology (IT)',
        'Business Information Technology (BBIT)',
        'Management Information Systems (MIS)',
        'Applied Statistics with IT',
        'Data Science / Data Analytics',
        'Law (LLB)',
        'Food Science & Technology',
        'Chemistry',
        'Applied Statistics',
        'Public Relations & Communication Studies',
        'Journalism / Media Studies',
        'Education - English / Literature',
        'Other'
    ) NOT NULL,
    role VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE safety_officers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    department VARCHAR(255) NOT NULL,
    course VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE forwarded_applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    application_id INT NOT NULL,
    supervisor_id INT NOT NULL,
    forwarded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE,
    FOREIGN KEY (supervisor_id) REFERENCES supervisors(id) ON DELETE CASCADE
);



-- First, create a temporary column to store the course values
ALTER TABLE applications 
ADD COLUMN temp_course VARCHAR(255);

-- Copy the existing course values to the temporary column
UPDATE applications 
SET temp_course = course;

-- Drop the original course column
ALTER TABLE applications 
DROP COLUMN course;

-- Recreate the course column as ENUM with all possible course values
ALTER TABLE applications 
ADD COLUMN course ENUM(
    'Agriculture (General)',
    'Agronomy & Soil Science',
    'Agriculture Economics',
    'Agribusiness Management',
    'Agriculture Extension and Education',
    'Horticulture',
    'Mechanical Engineering',
    'Chemical Engineering',
    'Civil Engineering',
    'Electrical Engineering',
    'Environmental Engineering',
    'Sugar Technology',
    'Building Technology / Construction Management',
    'Accounting / Finance',
    'Economics',
    'Insurance / Actuarial Studies',
    'Human Resource Management',
    'Business Administration',
    'Procurement',
    'Logistics & Supply Chain Management',
    'Project Management',
    'Marketing & Business Development',
    'Strategic Planning',
    'Computer Science',
    'Information Technology (IT)',
    'Business Information Technology (BBIT)',
    'Management Information Systems (MIS)',
    'Applied Statistics with IT',
    'Data Science / Data Analytics',
    'Law (LLB)',
    'Food Science & Technology',
    'Chemistry',
    'Applied Statistics',
    'Public Relations & Communication Studies',
    'Journalism / Media Studies',
    'Education - English / Literature',
    'Other (Please Specify in Motivation)'
) NOT NULL;

-- Copy the values back from the temporary column
UPDATE applications 
SET course = temp_course 
WHERE temp_course IN (
    'Agriculture (General)',
    'Agronomy & Soil Science',
    'Agriculture Economics',
    'Agribusiness Management',
    'Agriculture Extension and Education',
    'Horticulture',
    'Mechanical Engineering',
    'Chemical Engineering',
    'Civil Engineering',
    'Electrical Engineering',
    'Environmental Engineering',
    'Sugar Technology',
    'Building Technology / Construction Management',
    'Accounting / Finance',
    'Economics',
    'Insurance / Actuarial Studies',
    'Human Resource Management',
    'Business Administration',
    'Procurement',
    'Logistics & Supply Chain Management',
    'Project Management',
    'Marketing & Business Development',
    'Strategic Planning',
    'Computer Science',
    'Information Technology (IT)',
    'Business Information Technology (BBIT)',
    'Management Information Systems (MIS)',
    'Applied Statistics with IT',
    'Data Science / Data Analytics',
    'Law (LLB)',
    'Food Science & Technology',
    'Chemistry',
    'Applied Statistics',
    'Public Relations & Communication Studies',
    'Journalism / Media Studies',
    'Education - English / Literature',
    'Other (Please Specify in Motivation)'
);

-- Drop the temporary column
ALTER TABLE applications 
DROP COLUMN temp_course;