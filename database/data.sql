USE `earn&learndb`;

INSERT INTO `STUDENT` (`StudentMatric`, `StudentName`, `Email`, `Faculty`, `PhoneNumber`, `Password`, `Programme`) 
    VALUES  ('D032310245', 'Nur Aisyah Rahman', 'aisyah.rahman@student.utem.edu.my', 'FTMK', '012-3456781', 'abc123', ' Diploma in Computer Science'),
            ('B042210189', 'Muhammad Hakim Zulkifli', 'hakim.zulkifli@student.utem.edu.my', 'FTKEK', '012-3456782', 'abc123', 'Bachelor of Electronics Engineering'),
            ('B032310657', 'Siti Nur Athirah', 'athirah@student.utem.edu.my', 'FTMK', '012-3456783', 'abc123', 'Bachelor in Software Engineering'),
            ('B065210321', 'Daniel Lim Wei Sheng', 'daniel.lim@student.utem.edu.my', 'FTMK', '012-3456784', 'abc123', 'Bachelor of Information Technology');

INSERT INTO `HEPA` (`HEPAID`, `AdminName`, `Email`, `PhoneNumber`, `Password`)
    VALUES  (1, 'Siti Hajar Ahmad', 'siti.hajar@utem.edu.my', '06-2701001', 'HP123');

INSERT INTO `PTJ` (`PTJID`, `HEPAID`, `PTJName`) 
    VALUES  (1, 1, 'Fakulti Teknologi Maklumat dan Komunikasi'),
            (2, 1, 'Perpustakaan Laman Hikmah'),
            (3, 1, 'Pusat Sukan UTeM');

INSERT INTO `PTJ_EMPLOYEE` (`PTJEmployeeID`, `PTJID`, `PTJEmployeeName`, `Email`, `PhoneNumber`, `Password`) 
    VALUES  (1, 1, 'Dr. Farid Rahman', 'farid.rahman@utem.edu.my', '012-3456789', 'PTJ123'),
            (2, 2, 'En. Salman Osman', 'salman.osman@utem.edu.my', '012-3456790', 'PTJ123'),
            (3, 3, 'En. Hakim Zainal', 'hakim.zainal@utem.edu.my', '012-3456791', 'PTJ123');

INSERT INTO `JOB_POSTING` (`JobID`, `PTJID`, `JobPosition`, `Location`, `WorkingDate`, `Schedule`, `PaymentPerHour`, `JobVacancy`, `JobStatus`) 
    VALUES  (1, 1, 'AJK Program UTeM Membaca 2026', 'Perpustakaan Laman Hikmah', '2026-06-10', 'Wed, 9:00 AM - 12:00 PM', 6.00, 2, 'Open'),
            (2, 1, 'AJK Sukan antara Fakulti (SAF) 2026', 'Pusat Sukan', '2026-06-12', 'Fri, 9:00 AM - 12:00 PM', 6.00, 3, 'Open'),
            (3, 1, 'AJK Program Colour Fun Run 2026 (Medic)', 'Fakulti Teknologi Kejuruteraan Mekanikal', '2026-06-15', 'Mon, 9:00 AM - 1:00 PM', 6.00, 2, 'Open'),
            (4, 1, 'AJK Program Go Green', 'Perpustakaan Laman Hikmah', '2026-06-18', 'Thu, 2:00 PM - 5:00 PM', 6.00, 1, 'Closed'),
            (5, 2, 'Pembantu Pembelajaran (FTMK)', 'Fakulti Teknologi dan Komunikasi', '2026-06-20', 'Sat, 10:00 AM - 2:00 PM', 6.00, 10, 'Open');

INSERT INTO `APPLICATION` (`ApplicationID`, `StudentMatric`, `JobID`, `ApplicationDate`, `ApplicationStatus`, `ApplicationDescription`) 
    VALUES  (1, 'D032310245', 1, '2026-05-24 10:15:00', 'Pending', 'Tersedia pada waktu pagi sebelum kelas petang.'),
            (2, 'B042210189', 2, '2026-05-23 14:20:00', 'Pending', 'Berpengalaman mengendalikan program'),
            (3, 'B032310657', 3, '2026-05-22 16:05:00', 'Pending', 'Mahir suntingan poster dan media sosial.Mempunyai asas pengobatan'),
            (4, 'B065210321', 4, '2026-05-21 11:30:00', 'Pending', 'Boleh membantu pelajar untuk menangkap pembelajaran dengan cepat.');

INSERT INTO `NOTIFICATIONS` (`NotificationID`, `StudentMatric`, `PTJID`, `HEPAID`, `ApplicationID`, `NotificationTitle`, `NotificationMessage`, `NotificationDateTime`, `ReadStatus`) 
    VALUES  (1, 'D032310245', 1, 1, 1, 'New student application', 'Nur Aisyah Rahman telah menghantar permohonan sebagai AJK Program UTeM Membaca 2026.', '2026-05-24 10:15:00', FALSE),
            (2, 'B042210189', 1, 1, 2, 'New student application', 'Muhammad Hakim Zulkifli telah menghantar permohonan sebagai AJK Sukan antara Fakulti (SAF) 2026.', '2026-05-23 14:20:00', FALSE);
