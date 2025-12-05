-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Oct 29, 2025 at 08:49 PM
-- Server version: 8.4.3
-- PHP Version: 8.3.16

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `sony_attachment`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `id` int NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_general_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `name`, `email`, `password`, `created_at`) VALUES
(1, 'Brian Onyango', 'otienobrian029@gmail.com', '$2y$10$At0SCfmb28FweSJF1kUYL.cKuH0OHSqHrRl3nZzy6CUC/4yghuqxa', '2025-06-01 15:55:56');

-- --------------------------------------------------------

--
-- Table structure for table `applications`
--

CREATE TABLE `applications` (
  `id` int NOT NULL,
  `user_id` int DEFAULT NULL,
  `department` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `phone_number` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `message` text COLLATE utf8mb4_general_ci,
  `gender` enum('Male','Female','Other','Prefer not to say') COLLATE utf8mb4_general_ci DEFAULT NULL,
  `skills` text COLLATE utf8mb4_general_ci,
  `motivation` text COLLATE utf8mb4_general_ci,
  `status` enum('pending','approved','rejected') COLLATE utf8mb4_general_ci DEFAULT 'pending',
  `document_path` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `reporting_date` date DEFAULT NULL,
  `medical_form_pdf` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `application_period` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `supervisor_id` int DEFAULT NULL,
  `course` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `applications`
--

INSERT INTO `applications` (`id`, `user_id`, `department`, `start_date`, `end_date`, `phone_number`, `message`, `gender`, `skills`, `motivation`, `status`, `document_path`, `reporting_date`, `medical_form_pdf`, `application_period`, `supervisor_id`, `course`, `created_at`) VALUES
(31, 21, 'ICT', '2025-09-20', '2025-12-13', '', 'This is a test application for approval testing', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL, NULL, 'Computer Science', '2025-09-13 17:16:37'),
(51, 1, 'Manufacturing', '2025-10-13', '2025-11-01', '0745959757', NULL, 'Male', 'am good in electrical', 'enginiering', 'approved', 'attachment_68ed0441e52a2.pdf', NULL, NULL, 'July 2025', NULL, 'Electrical Engineering', '2025-10-13 13:53:05'),
(52, 1, 'Manufacturing', '2025-10-19', '2025-11-08', '0745959757', NULL, 'Male', 'knnknkn', 'jbjbj', 'approved', 'attachment_68f51abb7a291.pdf', NULL, NULL, 'July 2025', NULL, 'Electrical Engineering', '2025-10-19 17:07:07'),
(53, 1, 'Manufacturing', '2025-10-19', '2025-11-08', '0745959757', NULL, 'Male', 'knnknkn', 'jbjbj', 'approved', 'attachment_68f51b5127904.pdf', NULL, NULL, 'July 2025', NULL, 'Electrical Engineering', '2025-10-19 17:09:37'),
(54, 1, 'Manufacturing', '2025-10-20', '2025-11-08', '0745959757', NULL, 'Male', 'ihfuehu', 'lejfenf', 'approved', 'attachment_68f5dcacc7d80.pdf', NULL, NULL, 'July 2025', NULL, 'Electrical Engineering', '2025-10-20 06:54:36'),
(55, 1, 'Manufacturing', '2025-10-29', '2025-11-08', '0745959757', NULL, 'Male', 'hjhjvjh', 'hjvjhvhj', 'pending', 'attachment_690229879649f.pdf', NULL, NULL, 'July 2025', NULL, 'Electrical Engineering', '2025-10-29 14:49:43');

-- --------------------------------------------------------

--
-- Table structure for table `application_approvals`
--

CREATE TABLE `application_approvals` (
  `id` int NOT NULL,
  `application_id` int NOT NULL,
  `supervisor_id` int NOT NULL,
  `action` enum('approved','rejected') COLLATE utf8mb4_general_ci NOT NULL,
  `reason` text COLLATE utf8mb4_general_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `application_approvals`
--

INSERT INTO `application_approvals` (`id`, `application_id`, `supervisor_id`, `action`, `reason`, `created_at`) VALUES
(11, 51, 3, 'approved', NULL, '2025-10-13 15:16:35'),
(12, 55, 3, 'approved', NULL, '2025-10-29 14:57:17');

-- --------------------------------------------------------

--
-- Table structure for table `courses`
--

CREATE TABLE `courses` (
  `id` int NOT NULL,
  `department_id` int NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(20) DEFAULT NULL,
  `description` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `courses`
--

INSERT INTO `courses` (`id`, `department_id`, `name`, `code`, `description`, `created_at`, `updated_at`) VALUES
(1, 1, 'Electrical Engineering', '001', 'This deals with electrical installations and and maintainance in the compony', '2025-10-13 13:27:05', '2025-10-13 13:27:05'),
(3, 2, 'Agricultural Engineering', '003', 'This course deals with constraction of firm stractures', '2025-10-29 19:18:46', '2025-10-29 19:18:46');

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `name`, `description`, `created_at`, `updated_at`) VALUES
(1, 'Manufacturing', 'this i a department that is oparating within the factory', '2025-10-13 13:23:58', '2025-10-13 13:23:58'),
(2, 'Agriculture', '', '2025-10-29 19:14:10', '2025-10-29 19:14:10');

-- --------------------------------------------------------

--
-- Table structure for table `forwarded_applications`
--

CREATE TABLE `forwarded_applications` (
  `id` int NOT NULL,
  `application_id` int NOT NULL,
  `supervisor_id` int NOT NULL,
  `forwarded_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `forwarded_applications`
--

INSERT INTO `forwarded_applications` (`id`, `application_id`, `supervisor_id`, `forwarded_at`) VALUES
(33, 51, 3, '2025-10-19 17:16:45'),
(34, 53, 3, '2025-10-20 06:15:13'),
(37, 53, 4, '2025-10-20 06:23:37'),
(38, 52, 3, '2025-10-20 06:28:55'),
(39, 52, 4, '2025-10-20 06:31:49'),
(40, 54, 3, '2025-10-20 06:55:59'),
(41, 54, 4, '2025-10-20 06:56:24');

-- --------------------------------------------------------

--
-- Table structure for table `general_forms`
--

CREATE TABLE `general_forms` (
  `id` int NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `file_path` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `general_forms`
--

INSERT INTO `general_forms` (`id`, `title`, `file_path`, `uploaded_at`) VALUES
(1, 'Medical Form', '684c4a4f00204_The Kisumu National Polytechnic 2.pdf', '2025-06-13 15:03:27'),
(2, 'PRODUCT FORM', '684c5af33680b_clearence.pdf', '2025-06-13 17:08:03'),
(6, 'Clearence form', '68c6c0a07468e_clearence.pdf', '2025-09-14 13:18:24');

-- --------------------------------------------------------

--
-- Table structure for table `interns`
--

CREATE TABLE `interns` (
  `id` int NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `phone` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `phone_number` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `interns`
--

INSERT INTO `interns` (`id`, `name`, `email`, `password`, `phone`, `phone_number`) VALUES
(1, 'Brian Onyango', 'otienobrian029@gmail.com', '$2y$10$Qh16EL2637YAIvquL.VFe.vl88Uv9TI5pli4elCl3DDk6OxGjti.e', '0745959757', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `internship_applications`
--

CREATE TABLE `internship_applications` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `course` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `department` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `status` enum('pending','approved','rejected') COLLATE utf8mb4_general_ci DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `attachment_pdf` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `application_period` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `internship_applications`
--

INSERT INTO `internship_applications` (`id`, `user_id`, `course`, `department`, `start_date`, `end_date`, `status`, `created_at`, `attachment_pdf`, `application_period`) VALUES
(44, 4, 'ELECTRICAL ENGINIERING', 'Electrical', '2025-08-22', '2025-09-06', 'approved', '2025-08-22 17:31:16', 'intern_doc_1755883876_68a8a96450925.pdf', 'July 2025'),
(45, 4, 'ELECTRICAL ENGINIERING', 'Electrical', '2025-08-22', '2025-08-22', 'rejected', '2025-08-22 17:34:14', 'intern_doc_1755884054_68a8aa1614183.pdf', 'July 2025'),
(46, 4, 'Electrical Engineering', 'Manufacturing', '2025-08-23', '2025-08-26', 'approved', '2025-08-23 10:41:50', 'intern_doc_1755945710_68a99aee30435.pdf', 'July 2025');

-- --------------------------------------------------------

--
-- Table structure for table `messages`
--

CREATE TABLE `messages` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `message` text COLLATE utf8mb4_general_ci NOT NULL,
  `status` enum('unread','read') COLLATE utf8mb4_general_ci DEFAULT 'unread',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `messages`
--

INSERT INTO `messages` (`id`, `user_id`, `message`, `status`, `created_at`) VALUES
(88, 4, 'Dear Brian Onyango,\n\nCongratulations! Your internship application at Sony Sugar Company LTD has been approved.\n\nPlease report on June 24, 2025 to the HR Office with the following documents:\n\n• 2 copies of your National ID\n• 4 copies of the NITA form signed by your institution\n• A copy of your Insurance Letter\n\nWe look forward to having you with us.\n\nHR Department\nSony Sugar Company LTD', 'read', '2025-08-23 10:43:57'),
(100, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'read', '2025-09-24 16:47:53'),
(102, 1, 'HI', 'read', '2025-09-30 16:21:40'),
(103, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-02 12:07:34'),
(104, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-02 12:07:58'),
(105, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-02 12:08:00'),
(106, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-02 12:08:35'),
(107, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-02 12:09:16'),
(108, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-02 12:12:32'),
(109, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-02 12:15:41'),
(110, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-02 12:19:16'),
(111, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-02 12:30:14'),
(112, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-02 12:30:53'),
(113, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'read', '2025-10-02 12:33:12'),
(114, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on September 30, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'read', '2025-10-02 12:40:01'),
(115, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on October 17, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-13 13:54:57'),
(116, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on October 17, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-20 06:15:00'),
(117, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on October 17, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-20 06:28:34'),
(118, 1, 'Dear Brian Onyango,\n\nYour attachment application has been approved. Kindly report on October 17, 2025. You are required to report with the following:\n\n• 2 copies of National ID\n• 4 copies of your NITA form (signed by institution)\n• A copy of your Insurance Letter\n\nGordon Opondo\nHuman Resource Manager\nSony Sugar Company LTD', 'unread', '2025-10-20 06:55:25');

-- --------------------------------------------------------

--
-- Table structure for table `safety_officers`
--

CREATE TABLE `safety_officers` (
  `id` int NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `department` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `course` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `phone` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `safety_officers`
--

INSERT INTO `safety_officers` (`id`, `name`, `email`, `password`, `department`, `course`, `created_at`, `phone`) VALUES
(1, 'Brian Onyango', 'otienobrian029@gmail.com', '$2y$10$lveOkIV/gxiv3IsIWG6cSuPVg8KW/npXJypNx2x353t.KMvwyr8QG', '', '', '2025-09-08 16:22:35', '0745959757'),
(3, 'omundo odhiambo peter', 'omundopeter6@gmail.com', '$2y$10$IF1QCOYV8C3/fVUO226WaOQ8MoTw77gWY1Ht0mF/jNkk9woIurd6C', '', '', '2025-09-08 16:49:28', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` int NOT NULL,
  `setting_key` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `setting_value` varchar(255) COLLATE utf8mb4_general_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`id`, `setting_key`, `setting_value`) VALUES
(1, 'reporting_date', '2025-10-30'),
(4, 'portal_status', 'open'),
(7, 'active_attachment_period', 'July 2025'),
(8, 'active_internship_period', 'July 2025');

-- --------------------------------------------------------

--
-- Table structure for table `supervisors`
--

CREATE TABLE `supervisors` (
  `id` int NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `passport` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `phone` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `department` enum('Agriculture Services','Manufacturing','Finance','Human Resources','Procurement','Marketing and Business Development','Information and Communication Technology (ICT)','Company Secretary / Legal Services','Quality Assurance','Audit','Planning and Strategy','Corporate Affairs & Communication','Other') COLLATE utf8mb4_general_ci NOT NULL,
  `course` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `supervisors`
--

INSERT INTO `supervisors` (`id`, `name`, `email`, `passport`, `phone`, `password`, `department`, `course`, `created_at`) VALUES
(2, 'Brian Onyango', 'otisbrian46@gmail.com', 'uploads/supervisors/supervisor_2_1757763378.jpg', '0745959757', '$2y$10$iyx4xtDIGTkiJdnF8DYyb.yw0L8EqgGIzWkCRME6JOCpUAGWSARYq', 'Finance', 'Economics', '2025-09-09 14:36:08'),
(3, 'Brian Onyango', 'otienobrian029@gmail.com', NULL, NULL, '$2y$10$ps0DmhSNauCDanVSeid0MOvUpSZAYvmV1D5RjazkPXogOmi7/3YfO', 'Manufacturing', 'Electrical Engineering', '2025-10-13 14:36:55'),
(4, 'Brian Onyango (Safety)', 'safety_1@sony.co.ke', NULL, NULL, '$2y$10$i7BVdQDFmcQVov2dYBQd5uohuu5.4retHbvjyciwz30Cwt90U1IG2', 'Agriculture Services', 'Safety Department', '2025-10-20 06:23:37');

-- --------------------------------------------------------

--
-- Table structure for table `supervisor_comments`
--

CREATE TABLE `supervisor_comments` (
  `id` int NOT NULL,
  `application_id` int NOT NULL,
  `supervisor_id` int NOT NULL,
  `comment` text COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `supervisor_table`
--

CREATE TABLE `supervisor_table` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `institution` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `course` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `application_id` int NOT NULL,
  `safety_officer_id` int NOT NULL,
  `officer_type` enum('safety_officer','supervisor') COLLATE utf8mb4_unicode_ci NOT NULL,
  `approval_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` enum('pending','approved','rejected') COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `notes` text COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `supervisor_table`
--

INSERT INTO `supervisor_table` (`id`, `user_id`, `name`, `email`, `institution`, `course`, `application_id`, `safety_officer_id`, `officer_type`, `approval_date`, `status`, `notes`) VALUES
(63, 1, 'Brian Onyango', 'otienobrian029@gmail.com', 'The Kisumu National Polytechnic', 'Electrical Engineering', 51, 1, 'safety_officer', '2025-10-13 14:16:24', 'approved', 'UIGUIGIU'),
(72, 1, 'Brian Onyango', 'otienobrian029@gmail.com', 'The Kisumu National Polytechnic', 'Electrical Engineering', 53, 1, 'safety_officer', '2025-10-20 06:23:37', 'approved', 'GGOD'),
(73, 1, 'Brian Onyango', 'otienobrian029@gmail.com', 'The Kisumu National Polytechnic', 'Electrical Engineering', 52, 1, 'safety_officer', '2025-10-20 06:31:49', 'approved', 'GOOD'),
(74, 1, 'Brian Onyango', 'otienobrian029@gmail.com', 'The Kisumu National Polytechnic', 'Electrical Engineering', 54, 1, 'safety_officer', '2025-10-20 06:56:24', 'approved', '');

-- --------------------------------------------------------

--
-- Table structure for table `time_off_requests`
--

CREATE TABLE `time_off_requests` (
  `id` int NOT NULL,
  `application_id` int NOT NULL,
  `supervisor_id` int NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `reason` text COLLATE utf8mb4_general_ci NOT NULL,
  `status` enum('pending','approved','rejected') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `institution` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `passport` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `phone` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `role` enum('internship','attachment') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'internship',
  `is_verified` tinyint(1) DEFAULT '0',
  `verification_code` varchar(6) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `token` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password`, `institution`, `passport`, `phone`, `role`, `is_verified`, `verification_code`, `token`, `created_at`) VALUES
(1, 'Brian Onyango', 'otienobrian029@gmail.com', '$2y$10$s0hin6p6kLB/BdpqLx5bCuxvT93GE2Kc4fb2qaFFkM0XuuJgjVyhq', 'The Kisumu National Polytechnic', 'passport_1758647445_68d2d495e398a.jpg', '0745959757', 'attachment', 1, NULL, NULL, '2025-09-13 17:16:32'),
(2, 'omundo odhiambo peter', 'omundopeter6@gmail.com', '$2y$10$nmfJlWlO.6Pv.VsVhZ5bi.Ud2dMDp5eRMIlrYxXRuqMVI6Uam0Qqm', 'The Kisumu national polytechnic', 'passport_1749050841_684065d999553.png', '0704809672', 'attachment', 0, NULL, NULL, '2025-09-13 17:16:32'),
(3, 'KEVIN OCHIENG', 'otieno20kevin@gmail.com', '$2y$10$YsaEpiRMjTh88qYPkMA.fOZj49gS0o36jXBZMTE2xearlhohnGif.', 'The Kisumu national polytechnic', 'passport_1749060576_68408be0cab7f.png', NULL, 'attachment', 0, NULL, NULL, '2025-09-13 17:16:32'),
(4, 'Brian Onyango', 'otisbrian46@gmail.com', '$2y$10$30N8pPal8R3ikjgz1c1B9O9/JVM4Wo3wicfzHnOhjhGplfnQEm0W6', 'The Kisumu national polytechnic', 'passport_1749670957_6849dc2d8b678.jpg', '0745959757', 'internship', 1, NULL, NULL, '2025-09-13 17:16:32'),
(5, 'OLUOCH JOSHUA', 'joshuaoluoch41@gmail.com', '$2y$10$rKtAmFUEC2PHvu1oleom0ewNcs66GtcJIPfPzKYQA7oahBzkHQjZy', 'The Kisumu national polytechnic', 'passport_1750142380_68510dac1ee10.jpg', '0111572271', 'attachment', 0, NULL, NULL, '2025-09-13 17:16:32'),
(8, 'Brian Onyango', 'anjelineauma@gmail.com', '$2y$10$GXAC9xxAhCblCCZ0pDpE9eCDKkxZcNRPOqlFapyn8ullA1cT0E4qi', 'The Kisumu national polytechnic', 'passport_1750177648_68519770320b4.jpg', '0745959757', 'internship', 0, NULL, NULL, '2025-09-13 17:16:32'),
(18, 'Brian Onyango', 'omarwaraka63@gmail.com', '$2y$10$Fv9wCEzhATbRtnSPUVsvre8yeZsAp/iEcAh1nieWsewB8vlXhSqX6', 'The Kisumu national polytechnic', 'passport_1751783262_686a175e71384.png', '0745959757', 'attachment', 1, '295437', NULL, '2025-09-13 17:16:32'),
(19, 'jiven ochieng', 'onsongojiven095@gmail.com', '$2y$10$znifbO0LHRyWVbCcnyhN5.L9HCGr3MJjSQ.OSWq/PC1008v2M8v2a', 'The Kisumu national polytechnic', 'passport_1751897843_686bd6f3db1a8.jpg', '0704431844', 'internship', 1, NULL, NULL, '2025-09-13 17:16:32'),
(20, 'OMBIRO BRIAN', 'ombirophilibra@gmail.com', '$2y$10$ArgNNEm.fnaScQGtRQj4q.hRIGoRIFsYhg114qpDvYsXheC22xW9O', 'The Kisumu national polytechnic', 'passport_1751898941_686bdb3db2ed5.png', '0796838085', 'internship', 1, NULL, NULL, '2025-09-13 17:16:32'),
(21, 'Test Applicant', 'test_applicant@example.com', '$2y$10$8YuQtjaoPnjSFYC01il7Z.IM2Lxe.r1nMLrPJ.L384KjIThJI1ZUi', 'Test University', NULL, '1234567890', '', 0, NULL, NULL, '2025-09-13 17:16:37');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `applications`
--
ALTER TABLE `applications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `supervisor_id` (`supervisor_id`);

--
-- Indexes for table `application_approvals`
--
ALTER TABLE `application_approvals`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_appr_application_id` (`application_id`),
  ADD KEY `idx_appr_supervisor_id` (`supervisor_id`),
  ADD KEY `idx_appr_created_at` (`created_at`);

--
-- Indexes for table `courses`
--
ALTER TABLE `courses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_department_id` (`department_id`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `forwarded_applications`
--
ALTER TABLE `forwarded_applications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `application_id` (`application_id`),
  ADD KEY `supervisor_id` (`supervisor_id`);

--
-- Indexes for table `general_forms`
--
ALTER TABLE `general_forms`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `interns`
--
ALTER TABLE `interns`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `internship_applications`
--
ALTER TABLE `internship_applications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `safety_officers`
--
ALTER TABLE `safety_officers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `supervisors`
--
ALTER TABLE `supervisors`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `supervisor_comments`
--
ALTER TABLE `supervisor_comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `application_id` (`application_id`),
  ADD KEY `supervisor_id` (`supervisor_id`);

--
-- Indexes for table `supervisor_table`
--
ALTER TABLE `supervisor_table`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_application` (`application_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `safety_officer_id` (`safety_officer_id`);

--
-- Indexes for table `time_off_requests`
--
ALTER TABLE `time_off_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `application_id` (`application_id`),
  ADD KEY `supervisor_id` (`supervisor_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `applications`
--
ALTER TABLE `applications`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=56;

--
-- AUTO_INCREMENT for table `application_approvals`
--
ALTER TABLE `application_approvals`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `courses`
--
ALTER TABLE `courses`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `forwarded_applications`
--
ALTER TABLE `forwarded_applications`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=42;

--
-- AUTO_INCREMENT for table `general_forms`
--
ALTER TABLE `general_forms`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `interns`
--
ALTER TABLE `interns`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `internship_applications`
--
ALTER TABLE `internship_applications`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=47;

--
-- AUTO_INCREMENT for table `messages`
--
ALTER TABLE `messages`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=119;

--
-- AUTO_INCREMENT for table `safety_officers`
--
ALTER TABLE `safety_officers`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=68;

--
-- AUTO_INCREMENT for table `supervisors`
--
ALTER TABLE `supervisors`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `supervisor_comments`
--
ALTER TABLE `supervisor_comments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `supervisor_table`
--
ALTER TABLE `supervisor_table`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=75;

--
-- AUTO_INCREMENT for table `time_off_requests`
--
ALTER TABLE `time_off_requests`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `applications`
--
ALTER TABLE `applications`
  ADD CONSTRAINT `applications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `applications_ibfk_2` FOREIGN KEY (`supervisor_id`) REFERENCES `supervisors` (`id`);

--
-- Constraints for table `application_approvals`
--
ALTER TABLE `application_approvals`
  ADD CONSTRAINT `fk_appr_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_appr_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `supervisors` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `courses`
--
ALTER TABLE `courses`
  ADD CONSTRAINT `courses_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `forwarded_applications`
--
ALTER TABLE `forwarded_applications`
  ADD CONSTRAINT `forwarded_applications_ibfk_1` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `forwarded_applications_ibfk_2` FOREIGN KEY (`supervisor_id`) REFERENCES `supervisors` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `internship_applications`
--
ALTER TABLE `internship_applications`
  ADD CONSTRAINT `internship_applications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `messages`
--
ALTER TABLE `messages`
  ADD CONSTRAINT `messages_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `supervisor_comments`
--
ALTER TABLE `supervisor_comments`
  ADD CONSTRAINT `supervisor_comments_ibfk_1` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `supervisor_comments_ibfk_2` FOREIGN KEY (`supervisor_id`) REFERENCES `supervisors` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `supervisor_table`
--
ALTER TABLE `supervisor_table`
  ADD CONSTRAINT `supervisor_table_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `supervisor_table_ibfk_2` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `supervisor_table_ibfk_3` FOREIGN KEY (`safety_officer_id`) REFERENCES `safety_officers` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `time_off_requests`
--
ALTER TABLE `time_off_requests`
  ADD CONSTRAINT `time_off_requests_ibfk_1` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `time_off_requests_ibfk_2` FOREIGN KEY (`supervisor_id`) REFERENCES `supervisors` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
