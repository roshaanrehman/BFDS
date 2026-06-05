-- ============================================================
-- BANK FRAUD DETECTION SYSTEM — COMPLETE DML
-- University: IMSciences | BSSE-A Semester 4
-- Authors   : Sarah Arif & Roshaan Rehman
-- ============================================================

USE bank_fraud_db;

-- ============================================================
-- 1. BRANCH DATA (10 rows)
-- ============================================================
INSERT INTO BRANCH (Branch_Name, City, Location, Phone, Manager_Name) VALUES
('HBL Gulberg Branch',        'Lahore',     '17-A Gulberg III, Main Boulevard, Lahore',          '04235761234', 'Tariq Mehmood'),
('MCB Saddar Branch',         'Karachi',    'I.I. Chundrigar Road, Saddar, Karachi',             '02132412345', 'Fareeha Siddiqui'),
('UBL Blue Area Branch',      'Islamabad',  'Blue Area, Jinnah Avenue, Islamabad',               '05128901122', 'Asad Ali Khan'),
('Meezan Bank DHA Branch',    'Lahore',     'DHA Phase 5, Commercial Zone, Lahore',              '04235219988', 'Sana Malik'),
('Allied Bank Clifton',       'Karachi',    'Clifton Block 5, Sea View Road, Karachi',           '02135480011', 'Imran Sheikh'),
('NBP F-10 Branch',           'Islamabad',  'F-10 Markaz, Islamabad',                            '05122345678', 'Rabia Noor'),
('Bank Alfalah GT Road',      'Rawalpindi', 'GT Road, Near Chandni Chowk, Rawalpindi',           '05198765432', 'Kamran Javed'),
('Habib Metro Johar',         'Karachi',    'Johar Chowrangi, Block 14, Karachi',                '02134567890', 'Nadia Hussain'),
('Faysal Bank Gulshan',       'Karachi',    'Gulshan-e-Iqbal Block 3, University Road, Karachi', '02133219988', 'Zubair Ahmed'),
('Standard Chartered PECHS',  'Karachi',    'PECHS Block 2, Shahrah-e-Faisal, Karachi',          '02134112233', 'Ayesha Raza');

-- ============================================================
-- 2. USERS (Admin + Investigators)
-- Passwords: all are bcrypt of "Admin@1234" / "Inv@1234"
-- In PHP: password_hash('Admin@1234', PASSWORD_BCRYPT)
-- ============================================================
INSERT INTO USERS (Username, Password_Hash, Full_Name, Email, Role) VALUES
('admin',       '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'admin@bankfraud.pk', 'Admin'),
('ali.hassan',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Ali Hassan',           'ali.hassan@bankfraud.pk',   'Investigator'),
('mariam.k',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Mariam Khalid',        'mariam.k@bankfraud.pk',     'Investigator'),
('tariq.f',     '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Tariq Farooq',         'tariq.f@bankfraud.pk',      'Investigator'),
('hina.baig',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Hina Baig',            'hina.baig@bankfraud.pk',    'Investigator'),
('zafar.iq',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Zafar Iqbal',          'zafar.iq@bankfraud.pk',     'Investigator');

-- ============================================================
-- 3. CUSTOMER DATA (15 rows — Pakistani context)
-- ============================================================
INSERT INTO CUSTOMER (Full_Name, CNIC, Phone, Email, Address, Date_Joined, Risk_Level) VALUES
('Roshaan Rehman',     '4210112345671', '03112345671', 'roshaan.rehman@gmail.com',   'House 12, Block C, Gulshan-e-Iqbal, Karachi',    '2021-03-15', 'Low'),
('Sarah Arif',         '3520198765432', '03218765432', 'sarah.arif@yahoo.com',        'Flat 5, DHA Phase 2, Lahore',                    '2022-07-22', 'Low'),
('Kamran Javed',       '3740256781234', '03337812345', 'kamran.javed@hotmail.com',    'Sector G-11/2, Islamabad',                       '2020-11-01', 'Medium'),
('Nadia Hussain',      '4220187654321', '03009876543', 'nadia.hussain@gmail.com',     'North Nazimabad Block H, Karachi',               '2023-01-10', 'Critical'),
('Bilal Saeed',        '3520165432198', '03451234567', 'bilal.saeed@gmail.com',       'Johar Town, Lahore',                             '2021-06-18', 'High'),
('Ayesha Tariq',       '3630254321987', '03214567890', 'ayesha.tariq@yahoo.com',      'Bahria Town Phase 4, Rawalpindi',                '2022-03-05', 'Low'),
('Usman Ghani',        '4210298765123', '03331122334', 'usman.ghani@gmail.com',       'Gulistan-e-Johar, Karachi',                      '2020-08-20', 'Low'),
('Zara Khan',          '3520132198765', '03119988776', 'zara.khan@hotmail.com',       'Model Town, Lahore',                             '2023-05-14', 'Low'),
('Faisal Mahmood',     '3840187651234', '03056677889', 'faisal.mahmood@gmail.com',    'Saddar, Rawalpindi',                             '2021-12-30', 'Medium'),
('Sana Mirza',         '4220143219876', '03334455667', 'sana.mirza@gmail.com',        'Clifton Block 4, Karachi',                       '2022-09-08', 'Low'),
('Hassan Raza',        '3520176543219', '03001122334', 'hassan.raza@gmail.com',       'Gulberg II, Lahore',                             '2021-04-11', 'Low'),
('Amna Sheikh',        '4210256789012', '03215566778', 'amna.sheikh@yahoo.com',       'Block 14, Federal B Area, Karachi',              '2022-11-25', 'Low'),
('Tariq Butt',         '3740298761234', '03337788990', 'tariq.butt@hotmail.com',      'I-8/3, Islamabad',                               '2020-05-17', 'High'),
('Mehwish Ali',        '4220154321098', '03009912345', 'mehwish.ali@gmail.com',       'PECHS Block 6, Karachi',                         '2023-08-01', 'Low'),
('Omar Farooq',        '3630287651098', '03218811990', 'omar.farooq@gmail.com',       'Satellite Town, Rawalpindi',                     '2021-09-14', 'Medium');

-- ============================================================
-- 4. INVESTIGATORS
-- ============================================================
INSERT INTO INVESTIGATOR (User_ID, Full_Name, Designation, Email, Phone, Department, Date_Joined, Status) VALUES
(2, 'Ali Hassan',    'Senior Fraud Analyst',  'ali.hassan@bankfraud.pk',  '03001234567', 'Fraud & Risk',        '2018-04-10', 'Active'),
(3, 'Mariam Khalid', 'Fraud Investigator',    'mariam.k@bankfraud.pk',    '03219988776', 'Fraud & Risk',        '2019-07-15', 'Active'),
(4, 'Tariq Farooq',  'Lead Investigator',     'tariq.f@bankfraud.pk',     '03331122334', 'Fraud & Risk',        '2017-01-20', 'Active'),
(5, 'Hina Baig',     'Junior Analyst',        'hina.baig@bankfraud.pk',   '03004455667', 'Compliance',          '2022-03-01', 'Active'),
(6, 'Zafar Iqbal',   'Senior Investigator',   'zafar.iq@bankfraud.pk',    '03336677889', 'Cyber Fraud Unit',    '2016-09-05', 'Active');

-- ============================================================
-- 5. ACCOUNTS (one per customer, varied types/branches)
-- ============================================================
INSERT INTO ACCOUNT (Customer_ID, Branch_ID, Account_Type, Balance, Status, Date_Opened) VALUES
(1,  1,  'Savings',  125000.00, 'Active',    '2021-03-15'),
(2,  4,  'Current',  890000.00, 'Active',    '2022-07-22'),
(3,  3,  'Savings',   45000.00, 'Active',    '2020-11-01'),
(4,  9,  'Business', 550000.00, 'Frozen',    '2023-01-10'),
(5,  4,  'Savings',   32000.00, 'Suspended', '2021-06-18'),
(6,  7,  'Fixed',    200000.00, 'Active',    '2022-03-05'),
(7,  1,  'Current',  780000.00, 'Active',    '2020-08-20'),
(8,  4,  'Savings',   15000.00, 'Active',    '2023-05-14'),
(9,  7,  'Business', 430000.00, 'Active',    '2021-12-30'),
(10, 10, 'Savings',   67000.00, 'Active',    '2022-09-08'),
(11, 1,  'Current',  310000.00, 'Active',    '2021-04-11'),
(12, 8,  'Savings',   85000.00, 'Active',    '2022-11-25'),
(13, 3,  'Business', 960000.00, 'Frozen',    '2020-05-17'),
(14, 10, 'Savings',   22000.00, 'Active',    '2023-08-01'),
(15, 7,  'Current',  175000.00, 'Active',    '2021-09-14');

-- ============================================================
-- 6. FRAUD RULES
-- ============================================================
INSERT INTO FRAUD_RULE (Rule_Name, Rule_Code, Description, Threshold, Time_Window, Count_Limit, Severity) VALUES
('Large Transaction',        'LARGE_TXN',   'Transaction exceeds PKR 200,000 threshold',              200000.00, NULL, NULL, 'High'),
('Night-Time Transaction',   'NIGHT_TXN',   'High-value transaction between 23:00–05:00',              50000.00, NULL, NULL, 'High'),
('Rapid Transactions',       'RAPID_TXN',   'More than 3 transactions from same account in 10 minutes',    NULL,   10,    3, 'High'),
('Blacklisted Customer',     'BLACKLIST',   'Transaction by a blacklisted customer',                       NULL, NULL, NULL, 'Critical'),
('VPN / Masked Location',    'VPN_MASKED',  'Transaction from VPN, unknown, or suspicious location',       NULL, NULL, NULL, 'High'),
('Dormant Account Activity', 'DORMANT',     'Account inactive for 90+ days suddenly transacts',            NULL,   90, NULL, 'Medium'),
('High-Risk Customer',       'HIGH_RISK',   'Transaction by a customer with High or Critical risk level',  NULL, NULL, NULL, 'Medium'),
('Rapid Withdrawal',         'RAPID_DRAW',  'Multiple withdrawals totalling > 100,000 within 1 hour',  100000.00,   60, NULL, 'Critical');

-- ============================================================
-- 7. TRANSACTIONS (20 rows — mix of normal + suspicious)
-- ============================================================
INSERT INTO TRANSACTION
  (Account_ID, To_Account_ID, Amount, Balance_Before, Balance_After, Trans_Type, Channel, Location, Trans_DateTime, Status, Reference_No, Remarks)
VALUES
(1,  NULL, 25000.00,  125000.00, 100000.00, 'Withdrawal', 'ATM',    'Karachi Airport ATM',         '2024-01-14 23:47:00', 'Success', 'TXN202401140001', 'Airport withdrawal'),
(2,  NULL, 500000.00, 890000.00, 390000.00, 'Transfer',   'Online', 'Online — Suspicious IP',      '2024-01-15 03:12:00', 'Success', 'TXN202401150002', 'Transfer to unknown'),
(3,  NULL, 5000.00,    45000.00,  40000.00, 'Deposit',    'Branch', 'UBL Islamabad Branch',        '2024-01-15 10:30:00', 'Success', 'TXN202401150003', 'Cash deposit'),
(6,  NULL, 75000.00,  200000.00, 125000.00, 'Withdrawal', 'ATM',    'Karachi Port ATM',            '2024-01-16 22:55:00', 'Success', 'TXN202401160004', 'Late night withdrawal'),
(7,  NULL, 12000.00,  780000.00, 768000.00, 'Transfer',   'Online', 'Lahore — Online Banking',     '2024-01-17 14:20:00', 'Success', 'TXN202401170005', 'Online transfer'),
(6,  NULL, 300000.00, 125000.00, 000000.00, 'Transfer',   'Online', 'Unknown Location',            '2024-01-18 02:30:00', 'Success', 'TXN202401180006', 'Unknown origin'),
(7,  NULL, 8000.00,   768000.00, 760000.00, 'Deposit',    'Branch', 'HBL Gulberg Branch',          '2024-01-19 11:00:00', 'Success', 'TXN202401190007', 'Branch deposit'),
(1,  NULL, 450000.00, 100000.00,  00000.00, 'Withdrawal', 'ATM',    'Hyderabad ATM',               '2024-01-20 23:59:00', 'Success', 'TXN202401200008', 'Large ATM withdrawal'),
(9,  NULL, 15000.00,  430000.00, 415000.00, 'Deposit',    'Branch', 'Bank Alfalah Rawalpindi',     '2024-01-21 09:15:00', 'Success', 'TXN202401210009', 'Regular deposit'),
(2,  NULL, 220000.00, 390000.00, 170000.00, 'Transfer',   'Online', 'VPN — Masked Location',       '2024-01-22 01:45:00', 'Success', 'TXN202401220010', 'VPN transfer'),
(10, NULL, 3500.00,    67000.00,  63500.00, 'Withdrawal', 'ATM',    'Karachi South ATM',           '2024-01-22 15:30:00', 'Success', 'TXN202401220011', 'Regular ATM'),
(11, NULL, 50000.00,  310000.00, 260000.00, 'Transfer',   'Online', 'Lahore — Mobile App',         '2024-01-23 10:00:00', 'Success', 'TXN202401230012', 'Mobile transfer'),
(12, NULL, 7500.00,    85000.00,  77500.00, 'Withdrawal', 'ATM',    'Karachi North ATM',           '2024-01-23 16:45:00', 'Success', 'TXN202401230013', 'Regular withdrawal'),
(9,  NULL, 280000.00, 415000.00, 135000.00, 'Withdrawal', 'ATM',    'Suspicious — Unknown ATM',    '2024-01-24 00:15:00', 'Success', 'TXN202401240014', 'Midnight suspicious'),
(15, NULL, 30000.00,  175000.00, 145000.00, 'Transfer',   'Online', 'Rawalpindi — Online',         '2024-01-24 12:00:00', 'Success', 'TXN202401240015', 'Regular transfer'),
(3,  NULL, 10000.00,   40000.00,  30000.00, 'Deposit',    'Branch', 'UBL Islamabad Branch',        '2024-01-25 09:00:00', 'Success', 'TXN202401250016', 'Monthly deposit'),
(7,  NULL, 400000.00, 760000.00, 360000.00, 'Transfer',   'Online', 'VPN — Foreign IP Detected',   '2024-01-25 02:22:00', 'Success', 'TXN202401250017', 'Foreign IP transfer'),
(11, NULL, 55000.00,  260000.00, 205000.00, 'Withdrawal', 'ATM',    'DHA Lahore ATM',              '2024-01-26 11:30:00', 'Success', 'TXN202401260018', 'Regular withdrawal'),
(8,  NULL, 5000.00,    15000.00,  10000.00, 'Deposit',    'Branch', 'Meezan DHA Lahore',           '2024-01-26 14:00:00', 'Success', 'TXN202401260019', 'Small deposit'),
(13, NULL, 750000.00, 960000.00, 210000.00, 'Transfer',   'Online', 'Unknown — Masked Location',   '2024-01-27 03:00:00', 'Success', 'TXN202401270020', 'Massive suspicious transfer');

-- ============================================================
-- 8. FRAUD ALERTS (manually seeded to match transactions)
-- ============================================================
INSERT INTO FRAUD_ALERT
  (Transaction_ID, Rule_ID, Customer_ID, Account_ID, Risk_Score, Alert_Type, Reason, Severity, Alert_Status, Alert_DateTime, Assigned_To)
VALUES
(1,  2, 1,  1,  72.00, 'Night-Time High-Value Transaction',   'Transaction of PKR 25,000 at 23:47 (outside business hours)',                                  'High',     'Under Review', '2024-01-14 23:50:00', 1),
(2,  1, 2,  2,  95.00, 'Large Transaction Threshold',         'Transaction amount PKR 500,000 exceeds threshold of PKR 200,000',                              'Critical', 'Open',         '2024-01-15 03:15:00', 3),
(2,  5, 2,  2,  85.00, 'Suspicious / VPN Location',           'Transaction location flagged as suspicious: Online — Suspicious IP',                           'High',     'Open',         '2024-01-15 03:15:00', 3),
(4,  2, 6,  6,  68.00, 'Night-Time High-Value Transaction',   'Transaction of PKR 75,000 at 22:55 (outside business hours)',                                  'High',     'Under Review', '2024-01-16 23:00:00', 2),
(6,  1, 6,  6,  90.00, 'Large Transaction Threshold',         'Transaction amount PKR 300,000 exceeds threshold of PKR 200,000',                              'Critical', 'Resolved',     '2024-01-18 02:35:00', 1),
(6,  5, 6,  6,  78.00, 'Suspicious / VPN Location',           'Transaction location flagged as suspicious: Unknown Location',                                 'High',     'Resolved',     '2024-01-18 02:35:00', 1),
(8,  1, 1,  1,  98.00, 'Large Transaction Threshold',         'Transaction amount PKR 450,000 exceeds threshold of PKR 200,000',                              'Critical', 'Open',         '2024-01-20 23:59:00', 4),
(8,  2, 1,  1,  88.00, 'Night-Time High-Value Transaction',   'Transaction of PKR 450,000 at 23:59 (outside business hours)',                                 'Critical', 'Open',         '2024-01-20 23:59:00', 4),
(10, 5, 2,  2,  80.00, 'Suspicious / VPN Location',           'Transaction location flagged as suspicious: VPN — Masked Location',                            'High',     'Under Review', '2024-01-22 01:50:00', 5),
(10, 1, 2,  2,  85.00, 'Large Transaction Threshold',         'Transaction amount PKR 220,000 exceeds threshold of PKR 200,000',                              'High',     'Under Review', '2024-01-22 01:50:00', 5),
(14, 2, 9,  9,  82.00, 'Night-Time High-Value Transaction',   'Transaction of PKR 280,000 at 00:15 (outside business hours)',                                 'Critical', 'Open',         '2024-01-24 00:20:00', 2),
(14, 1, 9,  9,  88.00, 'Large Transaction Threshold',         'Transaction amount PKR 280,000 exceeds threshold of PKR 200,000',                              'High',     'Open',         '2024-01-24 00:20:00', 2),
(17, 5, 7,  7,  88.00, 'Suspicious / VPN Location',           'Transaction location flagged as suspicious: VPN — Foreign IP Detected',                        'Critical', 'Under Review', '2024-01-25 02:25:00', 3),
(17, 1, 7,  7,  95.00, 'Large Transaction Threshold',         'Transaction amount PKR 400,000 exceeds threshold of PKR 200,000',                              'Critical', 'Under Review', '2024-01-25 02:25:00', 3),
(20, 1, 13, 13, 99.00, 'Large Transaction Threshold',         'Transaction amount PKR 750,000 exceeds threshold of PKR 200,000',                              'Critical', 'Open',         '2024-01-27 03:05:00', 1),
(20, 5, 13, 13, 90.00, 'Suspicious / VPN Location',           'Transaction location flagged as suspicious: Unknown — Masked Location',                        'Critical', 'Open',         '2024-01-27 03:05:00', 1);

-- ============================================================
-- 9. INVESTIGATION CASES
-- ============================================================
INSERT INTO INVESTIGATION_CASE
  (Alert_ID, Investigator_ID, Case_Title, Case_Status, Priority, Date_Opened, Date_Closed, Summary, Resolution)
VALUES
(1,  1, 'Airport ATM Night Withdrawal — Roshaan Rehman',       'In Progress',              'High',     '2024-01-15', NULL,         'Reviewing CCTV footage from airport ATM. Customer claims legitimate travel.', NULL),
(2,  3, 'Large Online Transfer Suspicious IP — Sarah Arif',    'Escalated',                'Critical', '2024-01-15', NULL,         'IP traced to foreign VPN server. Unusual destination account.', NULL),
(4,  2, 'Night High-Value ATM — Ayesha Tariq',                 'In Progress',              'High',     '2024-01-17', NULL,         'Customer contacted. Verifying transaction authenticity.', NULL),
(5,  1, 'Large Transfer Unknown Location — Ayesha Tariq',      'Closed - Fraud Confirmed', 'Critical', '2024-01-18', '2024-01-25', 'Fraud confirmed. Unauthorized transfer from Ayesha Tariq account.', 'Customer blacklisted. Account frozen. FIR filed.'),
(7,  4, 'Midnight Large ATM Withdrawal — Roshaan Rehman',      'Open',                     'Critical', '2024-01-21', NULL,         'ATM location (Hyderabad) does not match customer home city (Karachi). Possibly stolen card.', NULL),
(9,  5, 'VPN Masked Transfer — Sarah Arif',                    'In Progress',              'High',     '2024-01-22', NULL,         'VPN usage confirmed. Account temporarily restricted pending review.', NULL),
(11, 2, 'Midnight Large Withdrawal — Faisal Mahmood',          'Open',                     'Critical', '2024-01-24', NULL,         'ATM at unknown location at midnight. Customer profile mismatch.', NULL),
(13, 3, 'VPN Foreign IP Transfer — Usman Ghani',               'In Progress',              'Critical', '2024-01-25', NULL,         'Foreign IP detected. Transfer to unregistered account. Cyber fraud suspected.', NULL),
(15, 1, 'Massive Suspicious Transfer — Tariq Butt',            'Open',                     'Critical', '2024-01-27', NULL,         'PKR 750,000 transfer at 03:00 from VPN/masked location. Highest risk score in system.', NULL);

-- ============================================================
-- 10. CASE NOTES
-- ============================================================
INSERT INTO CASE_NOTE (Case_ID, Added_By, Note_Text) VALUES
(1, 2, 'CCTV footage requested from Karachi Airport security. Response pending.'),
(1, 2, 'Customer called — confirms travel to Karachi. Passport stamp verification requested.'),
(2, 4, 'IP geolocated to Ukraine. Transaction destination account registered 2 days ago — suspicious.'),
(2, 4, 'Account-to-account transfer chain identified. 3 hops before final destination. Money mule suspected.'),
(4, 1, 'Case escalated to Critical. Amount exceeds fraud threshold. Legal notified.'),
(6, 5, 'VPN provider identified as ProtonVPN. Legal request submitted for subscriber info.'),
(8, 4, 'Malware attack on customer device suspected. Customer advised to change credentials.'),
(9, 1, 'Tariq Butt has prior blacklist entry. New account opened under family member name suspected.');

-- ============================================================
-- 11. BLACKLIST
-- ============================================================
INSERT INTO BLACKLIST (Customer_ID, Case_ID, Reason, Date_Added, Added_By, Is_Active) VALUES
(4,  4, 'Fraud confirmed via Case #4. Large unauthorized online transfer through VPN. FIR filed with FIA.', '2024-01-25', 1, 1),
(5,  NULL, 'Multiple suspicious ATM withdrawals across different cities within 24 hours. Pattern indicates card cloning.', '2024-02-01', 1, 1),
(13, NULL, 'PKR 750,000 transfer at 03:00 via VPN masked location. Account opened specifically for fraud suspected.', '2024-01-28', 1, 1);

-- ============================================================
-- 12. AUDIT LOGS
-- ============================================================
INSERT INTO AUDIT_LOG (User_ID, Action, Module, Record_ID, New_Value, IP_Address) VALUES
(1, 'LOGIN',         'Authentication',   NULL, 'Admin logged in',            '192.168.1.1'),
(1, 'CREATE',        'Customer',         1,    'Customer Roshaan Rehman created', '192.168.1.1'),
(1, 'CREATE',        'Customer',         4,    'Customer Nadia Hussain created',  '192.168.1.1'),
(1, 'UPDATE',        'Account',          4,    'Account status changed to Frozen', '192.168.1.1'),
(1, 'CREATE',        'Blacklist',        1,    'Customer ID 4 added to blacklist', '192.168.1.1'),
(2, 'LOGIN',         'Authentication',   NULL, 'Ali Hassan logged in',            '192.168.1.2'),
(2, 'UPDATE',        'FraudAlert',       5,    'Alert #5 marked Resolved',        '192.168.1.2'),
(3, 'UPDATE',        'InvCase',          2,    'Case #2 escalated to Critical',   '192.168.1.3'),
(4, 'CREATE',        'CaseNote',         5,    'Note added to Case #5',           '192.168.1.4'),
(1, 'CREATE',        'Blacklist',        3,    'Customer ID 13 added to blacklist','192.168.1.1');

-- ============================================================
-- REPORTING & ANALYTICS QUERIES
-- ============================================================

-- Q1: Dashboard summary
SELECT * FROM vw_dashboard_summary;

-- Q2: Monthly transaction volume and fraud rate
SELECT
    DATE_FORMAT(Trans_DateTime, '%Y-%m')       AS Month,
    COUNT(*)                                    AS Total_Transactions,
    SUM(Amount)                                 AS Total_Volume,
    SUM(CASE WHEN Trans_Type='Withdrawal' THEN Amount ELSE 0 END) AS Withdrawal_Vol,
    SUM(CASE WHEN Trans_Type='Deposit'    THEN Amount ELSE 0 END) AS Deposit_Vol,
    SUM(CASE WHEN Trans_Type='Transfer'   THEN Amount ELSE 0 END) AS Transfer_Vol
FROM TRANSACTION
GROUP BY DATE_FORMAT(Trans_DateTime, '%Y-%m')
ORDER BY Month DESC;

-- Q3: Top 10 high-risk transactions
SELECT
    t.Transaction_ID,
    t.Reference_No,
    c.Full_Name,
    c.CNIC,
    a.Account_No,
    t.Amount,
    t.Trans_Type,
    t.Channel,
    t.Location,
    t.Trans_DateTime,
    MAX(fa.Risk_Score) AS Max_Risk_Score,
    COUNT(fa.Alert_ID) AS Alert_Count
FROM TRANSACTION     t
JOIN ACCOUNT         a  ON t.Account_ID   = a.Account_ID
JOIN CUSTOMER        c  ON a.Customer_ID  = c.Customer_ID
JOIN FRAUD_ALERT     fa ON t.Transaction_ID = fa.Transaction_ID
GROUP BY t.Transaction_ID, t.Reference_No, c.Full_Name, c.CNIC,
         a.Account_No, t.Amount, t.Trans_Type, t.Channel, t.Location, t.Trans_DateTime
ORDER BY Max_Risk_Score DESC
LIMIT 10;

-- Q4: Fraud alerts by severity count
SELECT
    Severity,
    COUNT(*)                                    AS Total_Alerts,
    SUM(CASE WHEN Alert_Status='Open'          THEN 1 ELSE 0 END) AS Open_Alerts,
    SUM(CASE WHEN Alert_Status='Under Review'  THEN 1 ELSE 0 END) AS Under_Review,
    SUM(CASE WHEN Alert_Status='Resolved'      THEN 1 ELSE 0 END) AS Resolved,
    SUM(CASE WHEN Alert_Status='False Positive' THEN 1 ELSE 0 END) AS False_Positive
FROM FRAUD_ALERT
GROUP BY Severity
ORDER BY FIELD(Severity,'Critical','High','Medium','Low');

-- Q5: Investigator workload
SELECT
    i.Full_Name         AS Investigator,
    i.Designation,
    i.Cases_Handled     AS Total_Cases_Assigned,
    COUNT(ic.Case_ID)   AS Active_Cases,
    COUNT(fa.Alert_ID)  AS Assigned_Alerts
FROM INVESTIGATOR       i
LEFT JOIN INVESTIGATION_CASE ic ON i.Investigator_ID = ic.Investigator_ID
    AND ic.Case_Status NOT LIKE 'Closed%'
LEFT JOIN FRAUD_ALERT   fa ON i.Investigator_ID = fa.Assigned_To
    AND fa.Alert_Status NOT IN ('Resolved','False Positive')
WHERE i.Status = 'Active'
GROUP BY i.Investigator_ID, i.Full_Name, i.Designation, i.Cases_Handled
ORDER BY i.Cases_Handled DESC;

-- Q6: Customers with multiple fraud alerts (high-risk profiling)
SELECT
    c.Customer_ID,
    c.Full_Name,
    c.CNIC,
    c.Risk_Level,
    COUNT(DISTINCT fa.Alert_ID)     AS Total_Alerts,
    COUNT(DISTINCT ic.Case_ID)      AS Total_Cases,
    MAX(fa.Risk_Score)              AS Max_Risk_Score,
    SUM(t.Amount)                   AS Total_Suspicious_Amount,
    bl.Date_Added                   AS Blacklisted_On
FROM CUSTOMER            c
JOIN FRAUD_ALERT         fa ON c.Customer_ID = fa.Customer_ID
JOIN TRANSACTION         t  ON fa.Transaction_ID = t.Transaction_ID
LEFT JOIN INVESTIGATION_CASE ic ON fa.Alert_ID = ic.Alert_ID
LEFT JOIN BLACKLIST       bl ON c.Customer_ID = bl.Customer_ID AND bl.Is_Active = 1
GROUP BY c.Customer_ID, c.Full_Name, c.CNIC, c.Risk_Level, bl.Date_Added
HAVING Total_Alerts > 0
ORDER BY Max_Risk_Score DESC, Total_Alerts DESC;

-- Q7: Blacklist report
SELECT
    b.Blacklist_ID,
    c.Full_Name,
    c.CNIC,
    c.Phone,
    c.Email,
    c.Risk_Level,
    b.Reason,
    b.Date_Added,
    u.Full_Name AS Added_By_User
FROM BLACKLIST    b
JOIN CUSTOMER     c ON b.Customer_ID = c.Customer_ID
JOIN USERS        u ON b.Added_By    = u.User_ID
WHERE b.Is_Active = 1
ORDER BY b.Date_Added DESC;

-- Q8: Open investigation cases with investigator and alert details
SELECT
    ic.Case_ID,
    ic.Case_Title,
    ic.Case_Status,
    ic.Priority,
    ic.Date_Opened,
    i.Full_Name       AS Investigator,
    fa.Alert_Type,
    fa.Severity,
    fa.Risk_Score,
    c.Full_Name       AS Customer,
    t.Amount,
    t.Trans_DateTime
FROM INVESTIGATION_CASE  ic
JOIN INVESTIGATOR         i  ON ic.Investigator_ID = i.Investigator_ID
JOIN FRAUD_ALERT          fa ON ic.Alert_ID        = fa.Alert_ID
JOIN TRANSACTION          t  ON fa.Transaction_ID  = t.Transaction_ID
JOIN CUSTOMER             c  ON fa.Customer_ID     = c.Customer_ID
WHERE ic.Case_Status NOT LIKE 'Closed%'
ORDER BY FIELD(ic.Priority,'Critical','High','Medium','Low'), ic.Date_Opened;

-- Q9: Daily fraud alert trend (last 30 days)
SELECT
    DATE(Alert_DateTime)  AS Alert_Date,
    COUNT(*)              AS Total_Alerts,
    SUM(CASE WHEN Severity='Critical' THEN 1 ELSE 0 END) AS Critical,
    SUM(CASE WHEN Severity='High'     THEN 1 ELSE 0 END) AS High,
    AVG(Risk_Score)       AS Avg_Risk_Score
FROM FRAUD_ALERT
WHERE Alert_DateTime >= DATE_SUB(NOW(), INTERVAL 30 DAY)
GROUP BY DATE(Alert_DateTime)
ORDER BY Alert_Date DESC;

-- Q10: Account status distribution
SELECT
    Status,
    COUNT(*)               AS Total_Accounts,
    SUM(Balance)           AS Total_Balance,
    AVG(Balance)           AS Avg_Balance,
    MAX(Balance)           AS Max_Balance
FROM ACCOUNT
GROUP BY Status;
