-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Erstellungszeit: 22. Apr 2026 um 06:12
-- Server-Version: 8.4.3
-- PHP-Version: 8.3.16

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Datenbank: `scanbase`
--

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `activities`
--

CREATE TABLE `activities` (
  `id` int NOT NULL,
  `device_id` int NOT NULL,
  `action` varchar(100) NOT NULL,
  `details` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Daten für Tabelle `activities`
--

INSERT INTO `activities` (`id`, `device_id`, `action`, `details`, `created_at`) VALUES
(61, 66, 'Angelegt', 'Neues Gerät eingebucht. Modell: Skorpio X5, P/N: 943500046', '2026-04-07 13:22:15'),
(62, 67, 'Angelegt', 'Neues Gerät eingebucht. Modell: Skorpio X5, P/N: 943500046', '2026-04-07 13:22:37'),
(63, 68, 'Angelegt', 'Neues Gerät eingebucht. Modell: Skorpio X5, P/N: 943500046', '2026-04-07 13:22:57'),
(64, 69, 'Angelegt', 'Neues Gerät eingebucht. Modell: Skorpio X5, P/N: 943500046', '2026-04-07 13:23:25'),
(65, 70, 'Angelegt', 'Neues Gerät eingebucht. Modell: Skorpio X5, P/N: 943500046', '2026-04-07 14:19:13'),
(66, 71, 'Angelegt', 'Neues Gerät eingebucht. Modell: Skorpio X5, P/N: 943500046', '2026-04-07 14:25:36'),
(70, 75, 'Angelegt', 'Neues Gerät beim Tausch erfasst', '2026-04-08 09:55:51'),
(72, 75, 'Tausch', 'Defekt: Audio/Mikrofon defekt. Ersatz: HS3100-OTH', '2026-04-08 09:56:16'),
(74, 75, 'Ausgemustert', 'Nicht reparierbar: Nicht reparierbar', '2026-04-08 10:53:54'),
(75, 77, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:50:57'),
(76, 78, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:51:10'),
(77, 79, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:51:21'),
(78, 80, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:51:49'),
(79, 81, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:51:57'),
(80, 82, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:52:04'),
(81, 83, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:52:10'),
(82, 84, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:52:18'),
(83, 85, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:52:25'),
(84, 86, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:52:32'),
(85, 87, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:52:39'),
(86, 88, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:52:46'),
(87, 89, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:52:51'),
(88, 90, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:52:58'),
(89, 91, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:53:02'),
(90, 92, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:53:06'),
(91, 93, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:53:12'),
(92, 94, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:53:18'),
(93, 95, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:53:23'),
(94, 96, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:53:31'),
(95, 97, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:53:38'),
(96, 98, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:53:44'),
(97, 99, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:53:50'),
(98, 100, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:53:56'),
(99, 101, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:54:01'),
(100, 102, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:54:06'),
(101, 103, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:54:10'),
(102, 104, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:54:17'),
(103, 105, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:54:23'),
(104, 106, 'Angelegt', 'Als defekt erfasst. Modell: HS3100', '2026-04-08 11:54:32'),
(105, 107, 'Angelegt', 'Ins Lager eingebucht. Modell: ', '2026-04-08 13:51:55'),
(106, 108, 'Angelegt', 'Ins Lager eingebucht. Modell: ', '2026-04-08 13:52:19'),
(107, 109, 'Angelegt', 'Neues Gerät eingebucht. Modell: Skorpio X5, P/N: 943500046, S/N: G23M46318', '2026-04-08 14:01:03'),
(108, 110, 'Angelegt', 'Neues Gerät eingebucht. Modell: Skorpio X5, P/N: 943500046, S/N: G23M46326', '2026-04-08 14:01:29'),
(109, 111, 'Angelegt', 'Neues Gerät beim Tausch erfasst', '2026-04-08 14:02:27'),
(110, 112, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-08 14:02:51'),
(111, 111, 'Tausch', 'Defekt: Audio/Mikrofon defekt. Ersatz: 3123M0063', '2026-04-08 14:02:51'),
(112, 112, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D70189', '2026-04-08 14:02:51'),
(113, 113, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-08 15:36:03'),
(114, 111, 'Tausch', 'Defekt: Audio/Mikrofon defekt. Ersatz: 3123M0049', '2026-04-08 15:36:03'),
(115, 113, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D70189', '2026-04-08 15:36:03'),
(116, 114, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-09 09:18:40'),
(117, 105, 'Tausch', 'Defekt: Audio/Mikrofon defekt. Ersatz: 1323M1474', '2026-04-09 09:18:40'),
(118, 114, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D70270', '2026-04-09 09:18:40'),
(119, 111, 'Ausgabe', 'Zugewiesen an: Max Mustermann (363636)', '2026-04-09 12:09:54'),
(120, 115, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-09 12:20:52'),
(121, 111, 'Tausch', 'Defekt: Gehäuse beschädigt. Ersatz: HS3100-OTH → Max Mustermann', '2026-04-09 12:20:52'),
(122, 115, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D70189 → Max Mustermann', '2026-04-09 12:20:52'),
(123, 116, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-09 14:38:48'),
(124, 111, 'Tausch', 'Defekt: Gehäuse beschädigt. Ersatz: 1323M1443', '2026-04-09 14:38:48'),
(125, 116, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D70189', '2026-04-09 14:38:48'),
(126, 117, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-13 14:14:24'),
(127, 99, 'Tausch', 'Defekt: Audio/Mikrofon defekt. Ersatz: 132JM1442', '2026-04-13 14:14:24'),
(128, 117, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D6CC2B', '2026-04-13 14:14:24'),
(129, 118, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-14 09:46:24'),
(130, 99, 'Tausch', 'Defekt: Sonstiges. Ersatz: 1323M1459', '2026-04-14 09:46:24'),
(131, 118, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D6CC2B', '2026-04-14 09:46:24'),
(132, 119, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-14 14:41:05'),
(133, 91, 'Tausch', 'Defekt: Sonstiges. Ersatz: 3123M0283', '2026-04-14 14:41:05'),
(134, 119, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D6CB2A', '2026-04-14 14:41:05'),
(135, 120, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-15 08:28:24'),
(136, 105, 'Tausch', 'Defekt: Sonstiges. Ersatz: 3123M0125', '2026-04-15 08:28:24'),
(137, 120, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D70270', '2026-04-15 08:28:24'),
(138, 121, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-15 10:54:57'),
(139, 105, 'Tausch', 'Defekt: Sonstiges. Ersatz: 3123M0040', '2026-04-15 10:54:57'),
(140, 121, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D70270', '2026-04-15 10:54:57'),
(142, 123, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-15 13:09:14'),
(143, 89, 'Tausch', 'Defekt: Gehäuse beschädigt. Ersatz: 1323M1464', '2026-04-15 13:09:14'),
(144, 123, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D6CC12', '2026-04-15 13:09:14'),
(145, 124, 'Angelegt', 'Ins Lager eingebucht. Modell: ', '2026-04-15 13:09:52'),
(150, 127, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-17 09:38:13'),
(151, 81, 'Tausch', 'Defekt: Audio/Mikrofon defekt. Ersatz: 3123M0292', '2026-04-17 09:38:13'),
(152, 127, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D6CB25', '2026-04-17 09:38:13'),
(153, 128, 'Angelegt', 'Ins Lager eingebucht. Modell: ', '2026-04-17 09:38:59'),
(154, 128, 'Zone', 'Zone: BTR Büro', '2026-04-17 09:40:53'),
(155, 129, 'Angelegt', 'Automatisch angelegt via Zone-Zuordnung. Modell: Skorpio X5, Zone: BTR Büro', '2026-04-17 12:02:40'),
(156, 129, 'Zone', 'Zone: BTR Büro', '2026-04-17 12:02:40'),
(157, 130, 'Angelegt', 'Automatisch angelegt via Zone-Zuordnung. Modell: Skorpio X5, Zone: BTR Büro', '2026-04-17 12:02:54'),
(158, 130, 'Zone', 'Zone: BTR Büro', '2026-04-17 12:02:54'),
(159, 131, 'Defekt', 'Defekt gemeldet von Koordinator Neu. Kategorie: Bildschirm defekt. Beschreibung: Keine ahnung', '2026-04-17 19:29:03'),
(160, 132, 'Defekt', 'Defekt gemeldet von Koordinator Neu. Kategorie: Akku defekt. Beschreibung: Kaputt', '2026-04-17 19:34:14'),
(161, 133, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-17 22:26:20'),
(162, 99, 'Tausch', 'Defekt: Scanner defekt. Ersatz: 45896523365', '2026-04-17 22:26:20'),
(163, 133, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D6CC2B', '2026-04-17 22:26:20'),
(164, 134, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-17 22:26:35'),
(165, 89, 'Tausch', 'Defekt: Scanner defekt. Ersatz: 47852', '2026-04-17 22:26:35'),
(166, 134, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D6CC12', '2026-04-17 22:26:35'),
(167, 135, 'Angelegt', 'Ins Lager eingebucht. Modell: ', '2026-04-17 22:26:45'),
(168, 136, 'Defekt', 'Defekt gemeldet von Koordinator Neu. Kategorie: Gehäuse beschädigt', '2026-04-17 22:34:32'),
(169, 137, 'Defekt', 'Defekt gemeldet von Koordinator Neu. Kategorie: Scanner liest nicht', '2026-04-17 22:34:39'),
(170, 138, 'Angelegt', 'Automatisch angelegt via Zone-Zuordnung. Modell: Skorpio X5, Zone: BTR Büro', '2026-04-17 22:47:52'),
(171, 138, 'Zone', 'Zone: BTR Büro', '2026-04-17 22:47:52'),
(172, 139, 'Angelegt', 'Automatisch angelegt via Standort-Panel. Modell: Skorpio X5, Zone: BTR Büro', '2026-04-17 22:51:41'),
(173, 139, 'Zone', 'Zone: BTR Büro', '2026-04-17 22:51:41'),
(174, 140, 'Angelegt', 'Automatisch angelegt via Zone-Zuordnung. Modell: Skorpio X5, Zone: Hardwarebox', '2026-04-17 22:54:55'),
(175, 140, 'Zone', 'Zone: Hardwarebox', '2026-04-17 22:54:55'),
(176, 141, 'Angelegt', 'Ins Lager eingebucht. Modell: ', '2026-04-18 23:46:42'),
(177, 142, 'Angelegt', 'Ins Lager eingebucht. Modell: ', '2026-04-18 23:47:05'),
(178, 143, 'Angelegt', 'Neues Gerät beim Tausch erfasst', '2026-04-18 23:47:20'),
(179, 143, 'Tausch', 'Defekt: Sonstiges. Ersatz: 123456', '2026-04-18 23:47:26'),
(180, 141, 'Ausgabe', 'Ersatz für defektes Gerät 456123', '2026-04-18 23:47:26'),
(181, 141, 'Zone-Zuordnung', 'Zone zugeordnet: Zone H (durch Sami Yurdakul)', '2026-04-19 18:44:42'),
(182, 143, 'Zone-Zuordnung', 'Zone zugeordnet: Zone H (durch Sami Yurdakul)', '2026-04-19 18:44:50'),
(183, 142, 'Zone-Zuordnung', 'Zone zugeordnet: Zone H (durch Sami Yurdakul)', '2026-04-19 18:44:53'),
(184, 136, 'Zone-Zuordnung', 'Zone zugeordnet: Zone H (durch Sami Yurdakul)', '2026-04-19 18:44:54'),
(185, 131, 'Zone-Zuordnung', 'Zone zugeordnet: Zone L (durch Sami Yurdakul)', '2026-04-19 18:44:56'),
(186, 140, 'Zone-Zuordnung', 'Zone zugeordnet: Zone L (durch Sami Yurdakul)', '2026-04-19 18:44:58'),
(187, 139, 'Zone-Zuordnung', 'Zone zugeordnet: Zone L (durch Sami Yurdakul)', '2026-04-19 18:44:59'),
(188, 135, 'Zone-Zuordnung', 'Zone zugeordnet: Zone L (durch Sami Yurdakul)', '2026-04-19 18:45:01'),
(189, 137, 'Zone-Zuordnung', 'Zone zugeordnet: Zone X (durch Sami Yurdakul)', '2026-04-19 18:45:03'),
(190, 132, 'Zone-Zuordnung', 'Zone zugeordnet: Zone X (durch Sami Yurdakul)', '2026-04-19 18:45:05'),
(191, 138, 'Zone-Zuordnung', 'Zone zugeordnet: Zone X (durch Sami Yurdakul)', '2026-04-19 18:45:06'),
(192, 71, 'Zone-Zuordnung', 'Zone zugeordnet: Zone X (durch Sami Yurdakul)', '2026-04-19 18:45:07'),
(193, 66, 'Zone-Zuordnung', 'Zone zugeordnet: Zone X (durch Sami Yurdakul)', '2026-04-19 18:45:10'),
(194, 69, 'Zone-Zuordnung', 'Zone zugeordnet: Zone MP (durch Sami Yurdakul)', '2026-04-19 18:45:12'),
(195, 67, 'Zone-Zuordnung', 'Zone zugeordnet: Zone MP (durch Sami Yurdakul)', '2026-04-19 18:45:14'),
(196, 68, 'Zone-Zuordnung', 'Zone zugeordnet: Zone MP (durch Sami Yurdakul)', '2026-04-19 18:45:15'),
(197, 70, 'Zone-Zuordnung', 'Zone zugeordnet: Zone MP (durch Sami Yurdakul)', '2026-04-19 18:45:17'),
(198, 130, 'Zone-Zuordnung', 'Zone zugeordnet: Zone MP (durch Sami Yurdakul)', '2026-04-19 18:45:19'),
(199, 129, 'Zone-Zuordnung', 'Zone zugeordnet: Zone MP (durch Sami Yurdakul)', '2026-04-19 18:45:22'),
(200, 128, 'Zone-Zuordnung', 'Zone zugeordnet: Zone DW (durch Sami Yurdakul)', '2026-04-19 18:45:23'),
(201, 109, 'Zone-Zuordnung', 'Zone zugeordnet: Zone DW (durch Sami Yurdakul)', '2026-04-19 18:45:28'),
(202, 110, 'Zone-Zuordnung', 'Zone zugeordnet: Wareneingang (durch Sami Yurdakul)', '2026-04-19 18:45:29'),
(203, 124, 'Zone-Zuordnung', 'Zone zugeordnet: Zana (durch Sami Yurdakul)', '2026-04-19 18:45:30'),
(204, 144, 'Angelegt', 'Automatisch angelegt via Standort-Panel. Modell: Skorpio X5, Zone: Hardwarebox', '2026-04-19 18:51:01'),
(205, 144, 'Zone', 'Zone: Hardwarebox', '2026-04-19 18:51:01'),
(206, 145, 'Angelegt', 'Automatisch angelegt via Standort-Panel. Modell: Skorpio X5, Zone: Basis Team', '2026-04-19 18:51:08'),
(207, 145, 'Zone', 'Zone: Basis Team', '2026-04-19 18:51:08'),
(208, 141, 'Heimat-Zone', 'Heimat-Zone gesetzt: Zone H (durch Sami Yurdakul)', '2026-04-20 12:02:07'),
(209, 141, 'Zone-Zuordnung', 'Zone zugeordnet: Zone L (durch Sami Yurdakul) [Leihgabe]', '2026-04-20 12:02:16'),
(210, 141, 'Zone-Zuordnung', 'Zurück in Heimat-Zone: Zone H (durch Sami Yurdakul)', '2026-04-20 12:02:25'),
(211, 143, 'Heimat-Zone', 'Heimat-Zone gesetzt: Zone H (durch Sami Yurdakul)', '2026-04-20 12:51:35'),
(212, 142, 'Heimat-Zone', 'Heimat-Zone gesetzt: Zone H (durch Sami Yurdakul)', '2026-04-20 12:51:39'),
(213, 141, 'Zone-Zuordnung', 'Zone zugeordnet: Zone L (durch Sami Yurdakul) [Leihgabe]', '2026-04-20 12:51:48'),
(214, 142, 'Zone-Zuordnung', 'Zone zugeordnet: Zone X (durch Sami Yurdakul) [Leihgabe]', '2026-04-20 13:45:49'),
(215, 141, 'Zone-Zuordnung', 'Zurück in Heimat-Zone: Zone H (durch Sami Yurdakul)', '2026-04-20 13:45:59'),
(216, 146, 'Defekt', 'Defekt gemeldet aus Zone H von Koordinator Neu. Kategorie: Akku defekt', '2026-04-20 13:47:44'),
(217, 147, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst', '2026-04-20 15:03:32'),
(218, 105, 'Tausch', 'Defekt: Gehäuse beschädigt. Ersatz: 1323M1465', '2026-04-20 15:03:32'),
(219, 147, 'Ausgabe', 'Ersatz für defektes Gerät 001B41D70270', '2026-04-20 15:03:32'),
(220, 148, 'Defekt', 'Defekt gemeldet aus Zone H von Koordinator Neu. Kategorie: Bildschirm defekt', '2026-04-20 15:05:40'),
(221, 141, 'Zone-Zuordnung', 'Zone zugeordnet: Zone L (durch Sami Yurdakul) [Leihgabe]', '2026-04-20 15:20:21'),
(222, 142, 'Zone-Zuordnung', 'Zurück in Heimat-Zone: Zone H (durch Sami Yurdakul)', '2026-04-20 15:20:24'),
(223, 141, 'Zone-Zuordnung', 'Zurück in Heimat-Zone: Zone H (durch Sami Yurdakul)', '2026-04-20 15:20:27'),
(224, 137, 'Heimat-Zone', 'Heimat-Zone gesetzt: Zone MP (durch Sami Yurdakul)', '2026-04-20 15:20:36'),
(225, 132, 'Heimat-Zone', 'Heimat-Zone gesetzt: Zone MP (durch Sami Yurdakul)', '2026-04-20 15:20:39'),
(226, 138, 'Heimat-Zone', 'Heimat-Zone gesetzt: Zone MP (durch Sami Yurdakul)', '2026-04-20 15:20:42'),
(227, 71, 'Heimat-Zone', 'Heimat-Zone gesetzt: Zone MP (durch Sami Yurdakul)', '2026-04-20 15:20:44'),
(228, 66, 'Heimat-Zone', 'Heimat-Zone gesetzt: Zone MP (durch Sami Yurdakul)', '2026-04-20 15:20:47'),
(229, 137, 'Zone-Zuordnung', 'Zurück in Heimat-Zone: Zone MP (durch Sami Yurdakul)', '2026-04-20 15:20:50'),
(230, 138, 'Zone-Zuordnung', 'Zurück in Heimat-Zone: Zone MP (durch Sami Yurdakul)', '2026-04-20 15:20:53'),
(231, 132, 'Zone-Zuordnung', 'Zurück in Heimat-Zone: Zone MP (durch Sami Yurdakul)', '2026-04-20 15:20:55'),
(232, 71, 'Zone-Zuordnung', 'Zurück in Heimat-Zone: Zone MP (durch Sami Yurdakul)', '2026-04-20 15:20:58'),
(233, 66, 'Zone-Zuordnung', 'Zurück in Heimat-Zone: Zone MP (durch Sami Yurdakul)', '2026-04-20 15:21:00'),
(234, 141, 'Zone-Zuordnung', 'Zone zugeordnet: Zone L (durch Sami Yurdakul) [Leihgabe]', '2026-04-21 09:10:35'),
(235, 141, 'Zone-Zuordnung', 'Zurück in Heimat-Zone: Zone H (durch Sami Yurdakul)', '2026-04-21 09:10:52'),
(236, 149, 'Defekt', 'Defekt gemeldet aus Zone H von Koordinator Neu. Kategorie: Akku defekt', '2026-04-21 09:11:29'),
(237, 150, 'Defekt', 'Defekt gemeldet aus Zone H von Koordinator Neu. Kategorie: Bildschirm defekt. Beschreibung: NIO', '2026-04-21 13:25:01'),
(238, 151, 'Defekt', 'Defekt gemeldet aus Zone MP von Jan Luka. Kategorie: Bildschirm defekt. Beschreibung: xfcvcxvfb', '2026-04-21 13:31:41'),
(239, 152, 'Angelegt', 'Ins Lager eingebucht. Modell: ', '2026-04-21 19:06:32'),
(240, 150, 'Zur Reparatur verschickt', 'Zur Reparatur verschickt (durch Sami Yurdakul) · Notiz: 654785', '2026-04-21 19:23:35'),
(241, 152, 'Als defekt markiert', 'Direkt-Versand: Defekt-Grund \"Bildschirm defekt\" (vorher: Lager, durch Sami Yurdakul)', '2026-04-21 19:41:09'),
(242, 152, 'Zur Reparatur verschickt (Direkt)', 'Zur Reparatur verschickt (durch Sami Yurdakul) · Direkt-Versand, Grund: Bildschirm defekt', '2026-04-21 19:41:09'),
(243, 152, 'Repariert', 'Gerät repariert und ins Lager zurückgebucht', '2026-04-21 19:41:20'),
(244, 152, 'Als defekt markiert', 'Direkt-Versand: Defekt-Grund \"Tasten defekt\" (vorher: Lager, durch Sami Yurdakul)', '2026-04-21 19:41:41'),
(245, 152, 'Zur Reparatur verschickt (Direkt)', 'Zur Reparatur verschickt (durch Sami Yurdakul) · Direkt-Versand, Grund: Tasten defekt', '2026-04-21 19:41:41'),
(246, 152, 'Repariert', 'Gerät repariert und ins Lager zurückgebucht', '2026-04-21 19:42:20');

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `authorized_users`
--

CREATE TABLE `authorized_users` (
  `id` int NOT NULL,
  `personalnummer` varchar(50) NOT NULL,
  `role` enum('user','admin','superadmin','koordinator') NOT NULL DEFAULT 'user',
  `note` varchar(200) DEFAULT NULL,
  `registered` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Daten für Tabelle `authorized_users`
--

INSERT INTO `authorized_users` (`id`, `personalnummer`, `role`, `note`, `registered`, `created_at`) VALUES
(8, '141414', 'admin', NULL, 1, '2026-04-03 22:42:33'),
(9, '252525', 'user', NULL, 1, '2026-04-08 18:19:13'),
(10, '343434', 'superadmin', NULL, 1, '2026-04-14 07:54:16'),
(11, '454545', 'koordinator', NULL, 1, '2026-04-17 19:13:30'),
(12, '787878', 'koordinator', NULL, 1, '2026-04-21 13:29:42');

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `defect_reports`
--

CREATE TABLE `defect_reports` (
  `id` int NOT NULL,
  `device_id` int NOT NULL,
  `reported_by` int NOT NULL,
  `defect_category` varchar(100) NOT NULL,
  `description` text,
  `zone` varchar(100) DEFAULT NULL,
  `zone_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Daten für Tabelle `defect_reports`
--

INSERT INTO `defect_reports` (`id`, `device_id`, `reported_by`, `defect_category`, `description`, `zone`, `zone_id`, `created_at`) VALUES
(1, 131, 6, 'Bildschirm defekt', 'Keine ahnung', NULL, 1, '2026-04-17 17:29:03'),
(2, 132, 6, 'Akku defekt', 'Kaputt', NULL, 1, '2026-04-17 17:34:14'),
(3, 136, 6, 'Gehäuse beschädigt', '', NULL, 1, '2026-04-17 20:34:32'),
(4, 137, 6, 'Scanner liest nicht', '', NULL, 1, '2026-04-17 20:34:39'),
(5, 146, 6, 'Akku defekt', '', 'Zone H', 1, '2026-04-20 11:47:44'),
(6, 148, 6, 'Bildschirm defekt', '', 'Zone H', 1, '2026-04-20 13:05:40'),
(7, 149, 6, 'Akku defekt', '', 'Zone H', 1, '2026-04-21 07:11:29'),
(8, 150, 6, 'Bildschirm defekt', 'NIO', 'Zone H', 1, '2026-04-21 11:25:01'),
(9, 151, 7, 'Bildschirm defekt', 'xfcvcxvfb', 'Zone MP', 4, '2026-04-21 11:31:41');

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `devices`
--

CREATE TABLE `devices` (
  `id` int NOT NULL,
  `barcode` varchar(100) NOT NULL,
  `serial_number` varchar(100) DEFAULT NULL,
  `part_number` varchar(100) DEFAULT NULL,
  `device_type_code` varchar(100) DEFAULT NULL,
  `device_type` enum('scanner','kopfhoerer','ladegeraet') NOT NULL,
  `model` varchar(150) DEFAULT NULL,
  `manufacturer` varchar(150) DEFAULT NULL,
  `manufacture_date` varchar(50) DEFAULT NULL,
  `status` enum('lager','einsatz','defekt','reparatur','ausgemustert') NOT NULL DEFAULT 'lager',
  `employee_id` int DEFAULT NULL,
  `location_id` int DEFAULT NULL,
  `zone_id` int DEFAULT NULL COMMENT 'Heimat-Zone (nur für Scanner)',
  `home_zone_id` int DEFAULT NULL,
  `defect_category` varchar(100) DEFAULT NULL,
  `notes` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `sent_for_repair_at` datetime DEFAULT NULL COMMENT 'Wann das Gerät zur Reparatur verschickt wurde'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Daten für Tabelle `devices`
--

INSERT INTO `devices` (`id`, `barcode`, `serial_number`, `part_number`, `device_type_code`, `device_type`, `model`, `manufacturer`, `manufacture_date`, `status`, `employee_id`, `location_id`, `zone_id`, `home_zone_id`, `defect_category`, `notes`, `created_at`, `updated_at`, `sent_for_repair_at`) VALUES
(66, 'G23F11027', 'G23F11027', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, NULL, 4, 4, NULL, '', '2026-04-07 13:22:15', '2026-04-20 15:21:00', NULL),
(67, 'G23F11033', 'G23F11033', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, NULL, 4, NULL, NULL, '', '2026-04-07 13:22:37', '2026-04-19 18:45:14', NULL),
(68, 'G23F11034', 'G23F11034', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, NULL, 4, NULL, NULL, '', '2026-04-07 13:22:57', '2026-04-19 18:45:15', NULL),
(69, 'G23F11030', 'G23F11030', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, NULL, 4, NULL, NULL, '', '2026-04-07 13:23:25', '2026-04-19 18:45:12', NULL),
(70, 'G23F11041', 'G23F11041', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, NULL, 4, NULL, NULL, '', '2026-04-07 14:19:13', '2026-04-19 18:45:17', NULL),
(71, 'G23F11025', 'G23F11025', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, NULL, 4, 4, NULL, '', '2026-04-07 14:25:36', '2026-04-20 15:20:58', NULL),
(75, '001B41D7014E', '001B41D7014E', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'ausgemustert', NULL, NULL, NULL, NULL, 'Audio/Mikrofon defekt', 'Nicht reparierbar', '2026-04-08 09:55:51', '2026-04-08 10:53:54', NULL),
(77, '001B41D6CC01', '001B41D6CC01', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:50:57', '2026-04-08 11:50:57', NULL),
(78, '001B41D6CB26', '001B41D6CB26', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:51:10', '2026-04-08 11:51:10', NULL),
(79, '001B41D701E7', '001B41D701E7', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:51:21', '2026-04-08 11:51:21', NULL),
(80, '001B41D6BF77', '001B41D6BF77', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:51:49', '2026-04-08 11:51:49', NULL),
(81, '001B41D6CB25', '001B41D6CB25', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, 'Audio/Mikrofon defekt', NULL, '2026-04-08 11:51:57', '2026-04-17 09:38:13', NULL),
(82, '001B41D6CC23', '001B41D6CC23', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:52:04', '2026-04-08 11:52:04', NULL),
(83, '001B41D6C868', '001B41D6C868', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:52:10', '2026-04-08 11:52:10', NULL),
(84, '001B41D6C8D7', '001B41D6C8D7', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:52:18', '2026-04-08 11:52:18', NULL),
(85, '001B41D6C8DF', '001B41D6C8DF', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:52:25', '2026-04-08 11:52:25', NULL),
(86, '001B41D6C8E0', '001B41D6C8E0', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:52:32', '2026-04-08 11:52:32', NULL),
(87, '001B41D6BE88', '001B41D6BE88', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:52:39', '2026-04-08 11:52:39', NULL),
(88, '001B41D6CC28', '001B41D6CC28', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:52:46', '2026-04-08 11:52:46', NULL),
(89, '001B41D6CC12', '001B41D6CC12', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, 'Scanner defekt', NULL, '2026-04-08 11:52:51', '2026-04-17 22:26:35', NULL),
(90, '001B41D6BE02', '001B41D6BE02', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:52:58', '2026-04-08 11:52:58', NULL),
(91, '001B41D6CB2A', '001B41D6CB2A', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, 'Sonstiges', NULL, '2026-04-08 11:53:02', '2026-04-14 14:41:05', NULL),
(92, '001B41D6CC30', '001B41D6CC30', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:53:06', '2026-04-08 11:53:06', NULL),
(93, '001B41D6C040', '001B41D6C040', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:53:12', '2026-04-08 11:53:12', NULL),
(94, '001B41D6C913', '001B41D6C913', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:53:18', '2026-04-08 11:53:18', NULL),
(95, '001B41D6BF69', '001B41D6BF69', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:53:23', '2026-04-08 11:53:23', NULL),
(96, '001B41D6BE80', '001B41D6BE80', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:53:31', '2026-04-08 11:53:31', NULL),
(97, '001B41D6C8DA', '001B41D6C8DA', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:53:38', '2026-04-08 11:53:38', NULL),
(98, '001B41D6CC1F', '001B41D6CC1F', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:53:44', '2026-04-08 11:53:44', NULL),
(99, '001B41D6CC2B', '001B41D6CC2B', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, 'Scanner defekt', NULL, '2026-04-08 11:53:50', '2026-04-17 22:26:20', NULL),
(100, '001B41D6C057', '001B41D6C057', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:53:56', '2026-04-08 11:53:56', NULL),
(101, '001B41D6C978', '001B41D6C978', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:54:01', '2026-04-08 11:54:01', NULL),
(102, '001B41D6CC25', '001B41D6CC25', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:54:06', '2026-04-08 11:54:06', NULL),
(103, '001B41D7017B', '001B41D7017B', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:54:10', '2026-04-08 11:54:10', NULL),
(104, '001B41D6C05E', '001B41D6C05E', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:54:17', '2026-04-08 11:54:17', NULL),
(105, '001B41D70270', '001B41D70270', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, 'Gehäuse beschädigt', NULL, '2026-04-08 11:54:23', '2026-04-20 15:03:32', NULL),
(106, '001B41D6C876', '001B41D6C876', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 11:54:32', '2026-04-08 11:54:32', NULL),
(107, '943500046', '943500046', NULL, NULL, 'kopfhoerer', '', '', NULL, 'lager', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 13:51:55', '2026-04-08 13:51:55', NULL),
(108, 'G23M46319', 'G23M46319', NULL, NULL, 'kopfhoerer', '', '', NULL, 'lager', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 13:52:19', '2026-04-08 13:52:19', NULL),
(109, 'G23M46318', 'G23M46318', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, NULL, 5, NULL, NULL, '', '2026-04-08 14:01:03', '2026-04-19 18:45:28', NULL),
(110, 'G23M46326', 'G23M46326', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, NULL, 6, NULL, NULL, '', '2026-04-08 14:01:29', '2026-04-19 18:45:29', NULL),
(111, '001B41D70189', '001B41D70189', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'defekt', NULL, NULL, NULL, NULL, 'Gehäuse beschädigt', NULL, '2026-04-08 14:02:27', '2026-04-09 12:20:52', NULL),
(112, '3123M0063', '3123M0063', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 14:02:51', '2026-04-08 14:02:51', NULL),
(113, '3123M0049', '3123M0049', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-08 15:36:03', '2026-04-08 15:36:03', NULL),
(114, '1323M1474', '1323M1474', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-09 09:18:40', '2026-04-09 09:18:40', NULL),
(115, 'HS3100-OTH', 'HS3100-OTH', 'HS3100-OTH', NULL, 'kopfhoerer', 'HS3100 Headset', 'Zebra', NULL, 'einsatz', 2, NULL, NULL, NULL, NULL, NULL, '2026-04-09 12:20:52', '2026-04-09 12:20:52', NULL),
(116, '1323M1443', '1323M1443', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-09 14:38:48', '2026-04-09 14:38:48', NULL),
(117, '132JM1442', '132JM1442', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-13 14:14:24', '2026-04-13 14:14:24', NULL),
(118, '1323M1459', '1323M1459', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-14 09:46:24', '2026-04-14 09:46:24', NULL),
(119, '3123M0283', '3123M0283', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-14 14:41:05', '2026-04-14 14:41:05', NULL),
(120, '3123M0125', '3123M0125', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-15 08:28:24', '2026-04-15 08:28:24', NULL),
(121, '3123M0040', '3123M0040', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-15 10:54:57', '2026-04-15 10:54:57', NULL),
(123, '1323M1464', '1323M1464', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-15 13:09:14', '2026-04-15 13:09:14', NULL),
(124, 'G23M46417', 'G23M46417', NULL, NULL, 'scanner', '', '', NULL, 'lager', NULL, NULL, 7, NULL, NULL, NULL, '2026-04-15 13:09:52', '2026-04-19 18:45:30', NULL),
(127, '3123M0292', '3123M0292', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-17 09:38:13', '2026-04-17 09:38:13', NULL),
(128, 'G23M46314', 'G23M46314', NULL, NULL, 'scanner', '', '', NULL, 'lager', NULL, 1, 5, NULL, NULL, NULL, '2026-04-17 09:38:59', '2026-04-19 18:45:23', NULL),
(129, 'G23F11112', 'G23F11112', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, 1, 4, NULL, NULL, NULL, '2026-04-17 12:02:40', '2026-04-19 18:45:22', NULL),
(130, 'G23F11074', 'G23F11074', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, 1, 4, NULL, NULL, NULL, '2026-04-17 12:02:53', '2026-04-19 18:45:19', NULL),
(131, '4589652', '4589652', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'defekt', NULL, NULL, 2, NULL, 'Bildschirm defekt', 'Keine ahnung', '2026-04-17 19:29:03', '2026-04-19 18:44:56', NULL),
(132, '7845412', '7845412', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'defekt', NULL, NULL, 4, 4, 'Akku defekt', 'Kaputt', '2026-04-17 19:34:14', '2026-04-20 15:20:55', NULL),
(133, '45896523365', '45896523365', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-17 22:26:20', '2026-04-17 22:26:20', NULL),
(134, '47852', '47852', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-17 22:26:35', '2026-04-17 22:26:35', NULL),
(135, '74123', '74123', NULL, NULL, 'scanner', '', '', NULL, 'lager', NULL, NULL, 2, NULL, NULL, NULL, '2026-04-17 22:26:45', '2026-04-19 18:45:01', NULL),
(136, '458965', '458965', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'defekt', NULL, NULL, 1, NULL, 'Gehäuse beschädigt', '', '2026-04-17 22:34:32', '2026-04-19 18:44:54', NULL),
(137, '7456', '7456', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'defekt', NULL, NULL, 4, 4, 'Scanner liest nicht', '', '2026-04-17 22:34:39', '2026-04-20 15:20:50', NULL),
(138, '85456', '85456', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, 1, 4, 4, NULL, NULL, '2026-04-17 22:47:52', '2026-04-20 15:20:53', NULL),
(139, '58965', '58965', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, 1, 2, NULL, NULL, NULL, '2026-04-17 22:51:41', '2026-04-19 18:44:59', NULL),
(140, '5454545', '5454545', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, 2, 2, NULL, NULL, NULL, '2026-04-17 22:54:55', '2026-04-19 18:44:58', NULL),
(141, '123456', '123456', NULL, NULL, 'scanner', '', '', NULL, 'einsatz', NULL, NULL, 1, 1, NULL, NULL, '2026-04-18 23:46:42', '2026-04-21 09:10:52', NULL),
(142, '456789', '456789', NULL, NULL, 'scanner', '', '', NULL, 'lager', NULL, NULL, 1, 1, NULL, NULL, '2026-04-18 23:47:05', '2026-04-20 15:20:24', NULL),
(143, '456123', '456123', NULL, NULL, 'scanner', '', '', NULL, 'defekt', NULL, NULL, 1, 1, 'Sonstiges', NULL, '2026-04-18 23:47:20', '2026-04-20 12:51:35', NULL),
(144, '7458963', '7458963', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, 2, NULL, NULL, NULL, NULL, '2026-04-19 18:51:01', '2026-04-19 18:51:01', NULL),
(145, '8521354', '8521354', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'lager', NULL, 13, NULL, NULL, NULL, NULL, '2026-04-19 18:51:08', '2026-04-19 18:51:08', NULL),
(146, '852369', '852369', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'defekt', NULL, NULL, NULL, NULL, 'Akku defekt', '', '2026-04-20 13:47:44', '2026-04-20 13:47:44', NULL),
(147, '1323M1465', '1323M1465', NULL, NULL, 'kopfhoerer', 'HS3100', 'Zebra', NULL, 'einsatz', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-20 15:03:32', '2026-04-20 15:03:32', NULL),
(148, '87#4521', '87#4521', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'defekt', NULL, NULL, NULL, NULL, 'Bildschirm defekt', '', '2026-04-20 15:05:40', '2026-04-20 15:05:40', NULL),
(149, '7896325', '7896325', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'defekt', NULL, NULL, NULL, NULL, 'Akku defekt', '', '2026-04-21 09:11:29', '2026-04-21 09:11:29', NULL),
(150, '654785', '654785', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'reparatur', NULL, NULL, NULL, NULL, 'Bildschirm defekt', 'NIO', '2026-04-21 13:25:01', '2026-04-21 19:23:35', '2026-04-21 19:23:35'),
(151, '542', '542', '943500046', NULL, 'scanner', 'Skorpio X5', 'Datalogic', NULL, 'defekt', NULL, NULL, NULL, NULL, 'Bildschirm defekt', 'xfcvcxvfb', '2026-04-21 13:31:41', '2026-04-21 13:31:41', NULL),
(152, 'GM45M22563', 'GM45M22563', NULL, NULL, 'scanner', '', '', NULL, 'lager', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-21 19:06:32', '2026-04-21 19:42:20', NULL);

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `employees`
--

CREATE TABLE `employees` (
  `id` int NOT NULL,
  `personalnummer` varchar(50) NOT NULL,
  `vorname` varchar(100) NOT NULL,
  `nachname` varchar(100) NOT NULL,
  `aktiv` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Daten für Tabelle `employees`
--

INSERT INTO `employees` (`id`, `personalnummer`, `vorname`, `nachname`, `aktiv`, `created_at`) VALUES
(2, '363636', 'Max', 'Mustermann', 1, '2026-04-09 12:09:52');

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `locations`
--

CREATE TABLE `locations` (
  `id` int NOT NULL,
  `name` varchar(100) NOT NULL,
  `scanner_count` int NOT NULL DEFAULT '0',
  `kopfhoerer_count` int NOT NULL DEFAULT '0',
  `ladegeraet_count` int NOT NULL DEFAULT '0',
  `notes` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Daten für Tabelle `locations`
--

INSERT INTO `locations` (`id`, `name`, `scanner_count`, `kopfhoerer_count`, `ladegeraet_count`, `notes`, `created_at`, `updated_at`) VALUES
(1, 'BTR Büro', 2, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(2, 'Hardwarebox', 47, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(3, 'Rampe 501', 2, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(4, 'Schichtk. Büro', 13, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(5, 'UP', 12, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(6, 'Versand', 16, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(7, 'WE', 11, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(8, 'Zone D/W', 48, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(9, 'Zone M/P', 41, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(10, 'Zone X', 58, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(11, 'Nicht Gefunden', 29, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(12, 'Neu Verpackt', 44, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(13, 'Basis Team', 8, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41'),
(14, 'Gefunden EWM', 2, 0, 0, NULL, '2026-04-14 09:21:41', '2026-04-14 09:21:41');

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `part_numbers`
--

CREATE TABLE `part_numbers` (
  `id` int NOT NULL,
  `part_number` varchar(100) NOT NULL,
  `model` varchar(150) NOT NULL,
  `manufacturer` varchar(150) NOT NULL,
  `device_type` enum('scanner','kopfhoerer','ladegeraet') NOT NULL,
  `description` varchar(250) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Daten für Tabelle `part_numbers`
--

INSERT INTO `part_numbers` (`id`, `part_number`, `model`, `manufacturer`, `device_type`, `description`, `created_at`) VALUES
(1, '943500046', 'Skorpio X5', 'Datalogic', 'scanner', 'Hand Scanner', '2026-04-07 09:34:26'),
(2, '94ACC0274', 'Skorpio X5 4-Slot Charger', 'Datalogic', 'ladegeraet', 'Scanner Ladegerät', '2026-04-07 09:34:26'),
(3, 'HS3100-OTH', 'HS3100 Headset', 'Zebra', 'kopfhoerer', 'Bluetooth Headset', '2026-04-07 09:34:26'),
(4, 'SAC-HS3100-B8-01', 'HS3100 8-Slot Charger', 'Zebra', 'ladegeraet', 'Kopfhörer Ladegerät', '2026-04-07 09:34:26');

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `swaps`
--

CREATE TABLE `swaps` (
  `id` int NOT NULL,
  `defect_device_id` int NOT NULL,
  `replacement_device_id` int NOT NULL,
  `defect_category` varchar(100) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Daten für Tabelle `swaps`
--

INSERT INTO `swaps` (`id`, `defect_device_id`, `replacement_device_id`, `defect_category`, `created_at`) VALUES
(3, 111, 112, 'Audio/Mikrofon defekt', '2026-04-08 14:02:51'),
(4, 111, 113, 'Audio/Mikrofon defekt', '2026-04-08 15:36:03'),
(5, 105, 114, 'Audio/Mikrofon defekt', '2026-04-09 09:18:40'),
(6, 111, 115, 'Gehäuse beschädigt', '2026-04-09 12:20:52'),
(7, 111, 116, 'Gehäuse beschädigt', '2026-04-09 14:38:48'),
(8, 99, 117, 'Audio/Mikrofon defekt', '2026-04-13 14:14:24'),
(9, 99, 118, 'Sonstiges', '2026-04-14 09:46:24'),
(10, 91, 119, 'Sonstiges', '2026-04-14 14:41:05'),
(11, 105, 120, 'Sonstiges', '2026-04-15 08:28:24'),
(12, 105, 121, 'Sonstiges', '2026-04-15 10:54:57'),
(13, 89, 123, 'Gehäuse beschädigt', '2026-04-15 13:09:14'),
(14, 81, 127, 'Audio/Mikrofon defekt', '2026-04-17 09:38:13'),
(15, 99, 133, 'Scanner defekt', '2026-04-17 22:26:20'),
(16, 89, 134, 'Scanner defekt', '2026-04-17 22:26:35'),
(17, 143, 141, 'Sonstiges', '2026-04-18 23:47:26'),
(18, 105, 147, 'Gehäuse beschädigt', '2026-04-20 15:03:32');

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `users`
--

CREATE TABLE `users` (
  `id` int NOT NULL,
  `vorname` varchar(100) NOT NULL,
  `nachname` varchar(100) NOT NULL,
  `cdsid` varchar(50) NOT NULL,
  `personalnummer` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('user','admin','superadmin','koordinator') NOT NULL DEFAULT 'user',
  `zone_id` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_login` datetime DEFAULT NULL,
  `defects_seen_at` timestamp NULL DEFAULT NULL,
  `scanner_zones_seen_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Daten für Tabelle `users`
--

INSERT INTO `users` (`id`, `vorname`, `nachname`, `cdsid`, `personalnummer`, `password`, `role`, `zone_id`, `created_at`, `last_login`, `defects_seen_at`, `scanner_zones_seen_at`) VALUES
(1, 'Admin', 'ScanBase', 'admin', 'P-0001', '$2y$10$YlGx1xQfkxhPqxU0wOe8kuX6gRoSb.0j0fXqhPmKTQ7dEzPmVxXHe', 'admin', NULL, '2026-04-03 22:32:41', NULL, NULL, NULL),
(3, 'Sami', 'Yurdakul', 'Syurdaku@ford.com', '141414', '$2y$10$2FdFVtqohLCl9WJCD29fXuNA5U51ZPGfhCc5CQDw7PcM5QtoTWYEO', 'user', NULL, '2026-04-03 22:42:51', '2026-04-21 17:03:25', '2026-04-21 17:49:50', '2026-04-21 17:50:13'),
(4, 'Test', 'Muster', 'Admin@ford.com', '252525', '$2y$10$AEEU.lSXKYZjCbk5xorH9OpsFUFdRSzboBGJLqru/..e3j1xkNmpy', 'superadmin', NULL, '2026-04-08 18:19:22', '2026-04-21 21:03:40', NULL, NULL),
(5, 'Super', 'Admin', 'Syurda@ford.com', '343434', '$2y$10$xDRHL49rDTmDsq2NTWvZ4.e9XLt1M9k10zBa8TJdih3gmudzHvWzS', 'superadmin', NULL, '2026-04-14 07:54:42', '2026-04-14 13:15:57', NULL, NULL),
(6, 'Koordinator', 'Neu', 'Koordinator@ford.com', '454545', '$2y$10$nxruWtDEjs16TCkSiV861O2DjGiEFfkC3m.ljdNYnAAQdugTAUN2m', 'koordinator', 1, '2026-04-17 19:13:54', '2026-04-21 20:01:57', NULL, NULL),
(7, 'Jan', 'Luka', 'Luka@ford.com', '787878', '$2y$10$20B8REMpuRcnBdIQoezduOULV0kEV8Unp1LLyPCW5/lnPKlE2w3gi', 'koordinator', 4, '2026-04-21 13:30:00', '2026-04-21 13:31:17', NULL, NULL);

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `user_zones`
--

CREATE TABLE `user_zones` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `zone_id` int NOT NULL,
  `assigned_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `assigned_by` int DEFAULT NULL COMMENT 'user_id des Admins, der die Zuordnung gemacht hat'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `zones`
--

CREATE TABLE `zones` (
  `id` int NOT NULL,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int DEFAULT '0',
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Daten für Tabelle `zones`
--

INSERT INTO `zones` (`id`, `code`, `name`, `sort_order`, `active`, `created_at`) VALUES
(1, 'H', 'Zone H', 1, 1, '2026-04-19 16:14:01'),
(2, 'L', 'Zone L', 2, 1, '2026-04-19 16:14:01'),
(3, 'X', 'Zone X', 3, 1, '2026-04-19 16:14:01'),
(4, 'MP', 'Zone MP', 4, 1, '2026-04-19 16:14:01'),
(5, 'DW', 'Zone DW', 5, 1, '2026-04-19 16:14:01'),
(6, 'WE', 'Wareneingang', 6, 1, '2026-04-19 16:14:01'),
(7, 'ZANA', 'Zana', 7, 1, '2026-04-19 16:14:01');

--
-- Indizes der exportierten Tabellen
--

--
-- Indizes für die Tabelle `activities`
--
ALTER TABLE `activities`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_device` (`device_id`),
  ADD KEY `idx_created` (`created_at`);

--
-- Indizes für die Tabelle `authorized_users`
--
ALTER TABLE `authorized_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `personalnummer` (`personalnummer`),
  ADD KEY `idx_pnr` (`personalnummer`),
  ADD KEY `idx_registered` (`registered`);

--
-- Indizes für die Tabelle `defect_reports`
--
ALTER TABLE `defect_reports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_defect_reports_device` (`device_id`),
  ADD KEY `idx_defect_reports_user` (`reported_by`),
  ADD KEY `idx_defect_reports_date` (`created_at`),
  ADD KEY `idx_zone_id` (`zone_id`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indizes für die Tabelle `devices`
--
ALTER TABLE `devices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `barcode` (`barcode`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_type` (`device_type`),
  ADD KEY `idx_barcode` (`barcode`),
  ADD KEY `idx_serial` (`serial_number`),
  ADD KEY `idx_part` (`part_number`),
  ADD KEY `idx_employee` (`employee_id`),
  ADD KEY `idx_devices_location` (`location_id`),
  ADD KEY `idx_devices_zone_id` (`zone_id`),
  ADD KEY `idx_device_home_zone` (`home_zone_id`);

--
-- Indizes für die Tabelle `employees`
--
ALTER TABLE `employees`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `personalnummer` (`personalnummer`),
  ADD KEY `idx_pnr` (`personalnummer`),
  ADD KEY `idx_aktiv` (`aktiv`);

--
-- Indizes für die Tabelle `locations`
--
ALTER TABLE `locations`
  ADD PRIMARY KEY (`id`);

--
-- Indizes für die Tabelle `part_numbers`
--
ALTER TABLE `part_numbers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `part_number` (`part_number`),
  ADD KEY `idx_pn` (`part_number`);

--
-- Indizes für die Tabelle `swaps`
--
ALTER TABLE `swaps`
  ADD PRIMARY KEY (`id`),
  ADD KEY `defect_device_id` (`defect_device_id`),
  ADD KEY `replacement_device_id` (`replacement_device_id`);

--
-- Indizes für die Tabelle `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `cdsid` (`cdsid`),
  ADD UNIQUE KEY `personalnummer` (`personalnummer`),
  ADD KEY `idx_cdsid` (`cdsid`),
  ADD KEY `idx_pnr` (`personalnummer`),
  ADD KEY `idx_user_zone` (`zone_id`);

--
-- Indizes für die Tabelle `user_zones`
--
ALTER TABLE `user_zones`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_user_zone` (`user_id`,`zone_id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_zone` (`zone_id`),
  ADD KEY `fk_uz_assigner` (`assigned_by`);

--
-- Indizes für die Tabelle `zones`
--
ALTER TABLE `zones`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_code` (`code`);

--
-- AUTO_INCREMENT für exportierte Tabellen
--

--
-- AUTO_INCREMENT für Tabelle `activities`
--
ALTER TABLE `activities`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=247;

--
-- AUTO_INCREMENT für Tabelle `authorized_users`
--
ALTER TABLE `authorized_users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT für Tabelle `defect_reports`
--
ALTER TABLE `defect_reports`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT für Tabelle `devices`
--
ALTER TABLE `devices`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=153;

--
-- AUTO_INCREMENT für Tabelle `employees`
--
ALTER TABLE `employees`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT für Tabelle `locations`
--
ALTER TABLE `locations`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT für Tabelle `part_numbers`
--
ALTER TABLE `part_numbers`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT für Tabelle `swaps`
--
ALTER TABLE `swaps`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT für Tabelle `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT für Tabelle `user_zones`
--
ALTER TABLE `user_zones`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `zones`
--
ALTER TABLE `zones`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints der exportierten Tabellen
--

--
-- Constraints der Tabelle `activities`
--
ALTER TABLE `activities`
  ADD CONSTRAINT `activities_ibfk_1` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE CASCADE;

--
-- Constraints der Tabelle `defect_reports`
--
ALTER TABLE `defect_reports`
  ADD CONSTRAINT `defect_reports_ibfk_1` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `defect_reports_ibfk_2` FOREIGN KEY (`reported_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_defect_reports_zone` FOREIGN KEY (`zone_id`) REFERENCES `zones` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `devices`
--
ALTER TABLE `devices`
  ADD CONSTRAINT `fk_device_home_zone` FOREIGN KEY (`home_zone_id`) REFERENCES `zones` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_devices_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_devices_zone` FOREIGN KEY (`zone_id`) REFERENCES `zones` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `swaps`
--
ALTER TABLE `swaps`
  ADD CONSTRAINT `swaps_ibfk_1` FOREIGN KEY (`defect_device_id`) REFERENCES `devices` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `swaps_ibfk_2` FOREIGN KEY (`replacement_device_id`) REFERENCES `devices` (`id`) ON DELETE CASCADE;

--
-- Constraints der Tabelle `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_user_zone` FOREIGN KEY (`zone_id`) REFERENCES `zones` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `user_zones`
--
ALTER TABLE `user_zones`
  ADD CONSTRAINT `fk_uz_assigner` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_uz_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_uz_zone` FOREIGN KEY (`zone_id`) REFERENCES `zones` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
