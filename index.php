<?php
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = $_SESSION['user_id'];
$userRole = $_SESSION['role'];
$userName = $_SESSION['name'];
$isVC = ($userRole === 'admin');

// =================================================================================
// API BACKEND
// =================================================================================
if (isset($_GET['action'])) {
    header('Content-Type: application/json');

    // 1. FETCH MAILS (WITH PAGINATION)
    if ($_GET['action'] == 'fetch_mails') {
        $tab = $_GET['tab'] ?? 'received';
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = isset($_GET['limit']) ? $_GET['limit'] : 10;
        $params = [];

        $baseSql = "FROM mails m 
                JOIN users s ON m.registered_by = s.id 
                LEFT JOIN users r ON m.refferedTo = r.id ";

        $whereClause = "WHERE ";
        if ($tab == 'received') {
            $whereClause .= "m.refferedTo = ? ";
            $params[] = $userId;
        } else {
            $whereClause .= "m.registered_by = ? ";
            $params[] = $userId;
        }

        if (!empty($_GET['startDate']) && !empty($_GET['endDate'])) {
            $whereClause .= " AND m.recievedDate BETWEEN ? AND ? ";
            $params[] = $_GET['startDate'];
            $params[] = $_GET['endDate'];
        }

        if (!empty($_GET['search'])) {
            $term = "%" . $_GET['search'] . "%";
            $whereClause .= " AND (m.subject LIKE ? OR m.letterNo LIKE ?) ";
            $params[] = $term;
            $params[] = $term;
        }

        // Total Count for Pagination
        $countSql = "SELECT COUNT(m.id) as total " . $baseSql . $whereClause;
        $countStmt = $pdo->prepare($countSql);
        $countStmt->execute($params);
        $totalRows = $countStmt->fetch()['total'];

        // Get Data
        $sql = "SELECT m.*, s.name as registrar_name, r.name as receiver_name, r.department as receiver_dept " . $baseSql . $whereClause . " ORDER BY m.recievedDate DESC";

        if ($limit !== 'all') {
            $limit = (int) $limit;
            $offset = ($page - 1) * $limit;
            $sql .= " LIMIT $limit OFFSET $offset";
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode([
            'data' => $stmt->fetchAll(),
            'total' => $totalRows,
            'page' => $page,
            'limit' => $limit
        ]);
        exit;
    }

    // 2. ADMIN: GET PENDING USERS & COUNT
    if ($_GET['action'] == 'get_pending_users') {
        if (!$isVC) {
            echo json_encode([]);
            exit;
        }
        $stmt = $pdo->query("SELECT id, name, email, department FROM users WHERE is_approved = 0");
        echo json_encode($stmt->fetchAll());
        exit;
    }
    if ($_GET['action'] == 'get_pending_count') {
        if (!$isVC) {
            echo json_encode(['count' => 0]);
            exit;
        }
        $stmt = $pdo->query("SELECT COUNT(id) as count FROM users WHERE is_approved = 0");
        echo json_encode($stmt->fetch());
        exit;
    }

    // 3. ADMIN: GET NEXT LETTER NO (Numeric increment)
    if ($_GET['action'] == 'get_next_letter_no') {
        $stmt = $pdo->query("SELECT MAX(id) as max_id FROM mails");
        $row = $stmt->fetch();
        $nextId = ($row['max_id'] ? $row['max_id'] : 0) + 1;

        // Return simple integer
        echo json_encode(['letterNo' => $nextId]);
        exit;
    }

    // 4. ADD MAIL
    if ($_GET['action'] == 'add_mail' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$isVC) {
            echo json_encode(['error' => 'Unauthorized']);
            exit;
        }
        $d = json_decode(file_get_contents('php://input'), true);

        $refferedTo = ($d['refferedTo'] === 'other') ? null : $d['refferedTo'];
        $forwardedOther = ($d['refferedTo'] === 'other') ? $d['forwardedOther'] : null;

        $sql = "INSERT INTO mails (letterNo, recievedDate, subject, letterDate, letterNumer, vcDirective, refferedTo, forwarded_other, dateSentToReference, action, remarks, mailType, center, registered_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $d['letterNo'],
            $d['recievedDate'],
            $d['subject'],
            $d['letterDate'],
            $d['letterNumer'],
            $d['vcDirective'],
            $refferedTo,
            $forwardedOther,
            date('Y-m-d'),
            $d['remarks'],
            $d['mailType'],
            $d['center'],
            $userId
        ]);
        echo json_encode(['success' => true]);
        exit;
    }

    // 5. EDIT MAIL
    if ($_GET['action'] == 'edit_mail' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$isVC) {
            echo json_encode(['error' => 'Unauthorized']);
            exit;
        }
        $d = json_decode(file_get_contents('php://input'), true);

        $refferedTo = ($d['refferedTo'] === 'other') ? null : $d['refferedTo'];
        $forwardedOther = ($d['refferedTo'] === 'other') ? $d['forwardedOther'] : null;

        $stmt = $pdo->prepare("UPDATE mails SET letterNo=?, recievedDate=?, subject=?, letterDate=?, letterNumer=?, vcDirective=?, refferedTo=?, forwarded_other=?, remarks=?, mailType=?, center=? WHERE id=?");
        $stmt->execute([
            $d['letterNo'],
            $d['recievedDate'],
            $d['subject'],
            $d['letterDate'],
            $d['letterNumer'],
            $d['vcDirective'],
            $refferedTo,
            $forwardedOther,
            $d['remarks'],
            $d['mailType'],
            $d['center'],
            $d['id']
        ]);
        echo json_encode(['success' => true]);
        exit;
    }

    // 6. RECEIVER: ADD COMMENT
    if ($_GET['action'] == 'add_comment' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $d = json_decode(file_get_contents('php://input'), true);
        $stmt = $pdo->prepare("UPDATE mails SET receiver_comment = ? WHERE id = ? AND refferedTo = ?");
        $stmt->execute([$d['comment'], $d['id'], $userId]);
        echo json_encode(['success' => true]);
        exit;
    }

    // 7. UPDATE STATUS & DELETE
    if ($_GET['action'] == 'update_status' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $d = json_decode(file_get_contents('php://input'), true);
        $stmt = $pdo->prepare("UPDATE mails SET action = ? WHERE id = ? AND refferedTo = ?");
        $stmt->execute([$d['action'], $d['id'], $userId]);
        echo json_encode(['success' => true]);
        exit;
    }
    if ($_GET['action'] == 'delete_mail' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$isVC) {
            echo json_encode(['error' => 'Unauthorized']);
            exit;
        }
        $d = json_decode(file_get_contents('php://input'), true);
        $stmt = $pdo->prepare("DELETE FROM mails WHERE id = ?");
        $stmt->execute([$d['id']]);
        echo json_encode(['success' => true]);
        exit;
    }

    // 8. UPDATE PASSWORD
    if ($_GET['action'] == 'update_password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $d = json_decode(file_get_contents('php://input'), true);
        $newPass = password_hash($d['password'], PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->execute([$newPass, $userId]);
        echo json_encode(['success' => true]);
        exit;
    }

    // 9. GET USERS & APPROVE
    if ($_GET['action'] == 'get_users') {
        $stmt = $pdo->query("SELECT id, name, department FROM users WHERE is_approved = 1 AND id != $userId");
        echo json_encode($stmt->fetchAll());
        exit;
    }
    if ($_GET['action'] == 'approve_user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$isVC) {
            echo json_encode(['error' => 'Unauthorized']);
            exit;
        }
        $d = json_decode(file_get_contents('php://input'), true);
        $stmt = $pdo->prepare("UPDATE users SET is_approved = 1 WHERE id = ?");
        $stmt->execute([$d['id']]);
        echo json_encode(['success' => true]);
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mail Management System</title>
    <link rel="icon" type="image/png" href="logo2.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/js/all.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
    <style>
        .scroller::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .scroller::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 3px;
        }

        .scroller::-webkit-scrollbar-track {
            background: #f1f5f9;
        }

        .fade-in {
            animation: fadeIn 0.3s ease-in-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>

<body class="bg-slate-100 h-screen flex flex-col font-sans text-slate-800">

    <header class="bg-white shadow-sm z-10 sticky top-0">
        <div class="container mx-auto px-6 py-3 flex justify-between items-center">
            <div class="flex items-center gap-3">
                <img src="logo2.png" alt="Logo"
                    class="h-12 w-12 rounded-full shadow-md object-cover border border-slate-200"
                    onerror="this.src='https://via.placeholder.com/48'">
                <div>
                    <h1 class="text-xl font-bold text-slate-800 tracking-tight">Mail Management System</h1>
                    <p class="text-xs text-slate-500">University of Peradeniya</p>
                </div>
            </div>
            <div class="flex items-center gap-4">
                <div class="text-right hidden md:block">
                    <p class="text-sm font-semibold"><?php echo htmlspecialchars($userName); ?></p>
                    <p class="text-xs text-slate-500"><?php echo $isVC ? 'Vice Chancellor (Admin)' : 'Staff Member'; ?>
                    </p>
                </div>
                <button onclick="openPasswordModal()" class="text-slate-400 hover:text-blue-500 transition"
                    title="Change Password"><i class="fas fa-key fa-lg"></i></button>
                <a href="logout.php" class="text-slate-400 hover:text-red-500 transition" title="Logout"><i
                        class="fas fa-sign-out-alt fa-lg"></i></a>
            </div>
        </div>
    </header>

    <main class="flex-1 container mx-auto px-6 py-8 overflow-hidden flex flex-col">

        <div class="flex flex-col md:flex-row justify-between items-center mb-6 gap-4">
            <div class="flex bg-white p-1 rounded-xl shadow-sm border border-slate-200">
                <button onclick="switchTab('received')" id="tab-received"
                    class="px-6 py-2 rounded-lg text-sm font-semibold transition-all text-blue-600 bg-blue-50 shadow-sm">
                    <i class="fas fa-inbox mr-2"></i> Received
                </button>
                <button onclick="switchTab('sent')" id="tab-sent"
                    class="px-6 py-2 rounded-lg text-sm font-semibold transition-all text-slate-500 hover:text-slate-700">
                    <i class="fas fa-paper-plane mr-2"></i> Sent
                </button>
            </div>

            <?php if ($isVC): ?>
                <div class="flex gap-4 items-center">
                    <div class="relative">
                        <button onclick="openAccessModal()"
                            class="bg-purple-600 hover:bg-purple-700 text-white px-5 py-2.5 rounded-xl shadow-md transition flex items-center gap-2">
                            <i class="fas fa-users-cog"></i> <span class="hidden md:inline">Manage Access</span>
                        </button>
                        <span id="pendingBadge"
                            class="absolute -top-2 -right-2 bg-red-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full border-2 border-slate-100 shadow-sm hidden">0</span>
                    </div>

                    <button onclick="exportToPDF()"
                        class="bg-green-600 hover:bg-green-700 text-white px-5 py-2.5 rounded-xl shadow-md transition flex items-center gap-2">
                        <i class="fas fa-file-pdf"></i> <span class="hidden md:inline">Export PDF</span>
                    </button>

                    <button onclick="openModal('add')"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-xl shadow-md transition flex items-center gap-2">
                        <i class="fas fa-plus"></i> <span class="hidden md:inline">New Mail</span>
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <div class="bg-white rounded-2xl shadow-lg border border-slate-200 flex-1 overflow-hidden flex flex-col">
            <div class="p-4 border-b border-slate-100 flex flex-wrap gap-3 bg-slate-50 items-center justify-between">
                <div class="relative w-full md:w-auto">
                    <i class="fas fa-search absolute left-3 top-3 text-slate-400 text-xs"></i>
                    <input type="text" id="searchInput"
                        onkeyup="if(event.key === 'Enter') { currentPage = 1; loadMails(); }"
                        placeholder="Search subject or ID..."
                        class="pl-8 text-sm border rounded-lg px-3 py-2 w-full md:w-64 focus:ring-2 focus:ring-blue-500 outline-none">
                </div>
                <div class="flex items-center gap-2 bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                    <span class="text-xs font-bold text-slate-500 uppercase"><i class="far fa-calendar-alt mr-1"></i>
                        Date:</span>
                    <input type="date" id="startDate" class="text-xs border-none outline-none text-slate-600">
                    <span class="text-slate-300">|</span>
                    <input type="date" id="endDate" class="text-xs border-none outline-none text-slate-600">
                    <button onclick="currentPage = 1; loadMails();"
                        class="bg-slate-100 hover:bg-slate-200 text-blue-600 px-3 py-1 rounded text-xs font-bold transition">Apply</button>
                    <button onclick="clearDates()" class="text-red-300 hover:text-red-500 px-1"><i
                            class="fas fa-times"></i></button>
                </div>
            </div>

            <div class="overflow-auto scroller flex-1">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 sticky top-0 z-0 shadow-sm">
                        <tr class="text-xs uppercase text-slate-500 font-semibold tracking-wider">
                            <th class="px-6 py-4 border-b">Date Info</th>
                            <th class="px-6 py-4 border-b">Ref No / Center</th>
                            <th class="px-6 py-4 border-b w-1/3">Subject</th>
                            <th class="px-6 py-4 border-b">Partner</th>
                            <th class="px-6 py-4 border-b text-center">Status</th>
                            <th class="px-6 py-4 border-b text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="mailTableBody" class="text-sm text-slate-600 divide-y divide-slate-100"></tbody>
                </table>
            </div>

            <div class="p-3 bg-slate-50 border-t border-slate-100 flex justify-between items-center text-sm">
                <div class="text-slate-500" id="paginationInfo">Showing 0 to 0 of 0 entries</div>
                <div class="flex gap-1" id="paginationControls"></div>
            </div>
        </div>
    </main>

    <div id="accessModal"
        class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm hidden z-50 flex justify-center items-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg fade-in p-6">
            <div class="flex justify-between items-center mb-4 border-b pb-2">
                <h2 class="text-xl font-bold text-purple-700">Pending User Requests</h2>
                <button onclick="closeAccessModal()" class="text-slate-400 hover:text-red-500"><i
                        class="fas fa-times text-xl"></i></button>
            </div>
            <div id="pendingUserList" class="space-y-3 max-h-64 overflow-y-auto scroller"></div>
        </div>
    </div>

    <div id="passwordModal"
        class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm hidden z-50 flex justify-center items-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm fade-in p-6">
            <div class="flex justify-between items-center mb-4 border-b pb-2">
                <h2 class="text-lg font-bold text-slate-800">Change Password</h2>
                <button onclick="closePasswordModal()" class="text-slate-400 hover:text-red-500"><i
                        class="fas fa-times text-xl"></i></button>
            </div>
            <form onsubmit="updatePassword(event)" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-500 mb-1">New Password</label>
                    <input type="password" id="newPassword" required
                        class="w-full border p-2 rounded text-sm outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <button type="submit"
                    class="w-full bg-blue-600 text-white p-2 rounded hover:bg-blue-700 font-bold">Update</button>
            </form>
        </div>
    </div>

    <div id="viewModal"
        class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm hidden z-50 flex justify-center items-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl fade-in p-6">
            <div class="flex justify-between items-center mb-4 border-b pb-2">
                <h2 class="text-xl font-bold text-slate-800">Mail Details</h2>
                <button onclick="closeViewModal()" class="text-slate-400 hover:text-red-500"><i
                        class="fas fa-times text-xl"></i></button>
            </div>

            <div class="grid grid-cols-2 gap-4 text-sm bg-slate-50 p-4 rounded-lg border mb-4">
                <div><span class="font-bold text-slate-500">Letter No:</span> <span id="v_letterNo"></span></div>
                <div><span class="font-bold text-slate-500">Center:</span> <span id="v_center"></span></div>
                <div><span class="font-bold text-slate-500">Date Received:</span> <span id="v_date"></span></div>
                <div><span class="font-bold text-slate-500">Subject:</span> <span id="v_subject"
                        class="font-semibold text-blue-600"></span></div>
                <div class="col-span-2"><span class="font-bold text-slate-500">VC Directive:</span> <span
                        id="v_directive" class="bg-purple-100 text-purple-700 px-2 rounded"></span></div>
                <div class="col-span-2"><span class="font-bold text-slate-500">Remarks:</span> <span
                        id="v_remarks"></span></div>
            </div>

            <form onsubmit="saveReceiverComment(event)" class="space-y-3">
                <input type="hidden" id="v_mailId">
                <div>
                    <label class="block text-xs font-bold text-slate-500 mb-1">Your Comment / Reply</label>
                    <textarea id="v_comment" rows="3"
                        class="w-full border p-2 rounded text-sm outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="Add your notes or actions taken here..."></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="closeViewModal()"
                        class="px-4 py-2 bg-slate-200 rounded text-sm font-bold hover:bg-slate-300">Close</button>
                    <button type="submit"
                        class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded text-sm font-bold">Save
                        Comment</button>
                </div>
            </form>
        </div>
    </div>

    <div id="mailModal"
        class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm hidden z-50 flex justify-center items-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[90vh] overflow-y-auto scroller fade-in">
            <div class="p-6 border-b sticky top-0 bg-white z-10 flex justify-between items-center">
                <h2 id="modalTitle" class="text-xl font-bold text-slate-800">Add New Mail</h2>
                <button onclick="closeModal()" class="text-slate-400 hover:text-red-500"><i
                        class="fas fa-times text-xl"></i></button>
            </div>

            <form id="mailForm" onsubmit="submitMail(event)" class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">
                <input type="hidden" id="editMailId">

                <div class="space-y-4">
                    <h3 class="text-xs font-bold text-blue-600 uppercase tracking-wide mb-2">Basic Info</h3>

                    <div>
                        <label class="block text-xs font-bold text-slate-500 mb-1">Received Date</label>
                        <input type="date" id="recievedDate" required
                            class="w-full border p-2 rounded text-sm outline-none focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 mb-1">Letter No (Auto)</label>
                            <input type="text" id="letterNo" readonly
                                class="w-full border p-2 rounded text-sm bg-slate-100 text-slate-500 cursor-not-allowed font-mono outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 mb-1">Center</label>
                            <select id="center"
                                class="w-full border p-2 rounded text-sm outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">Select Center...</option>
                                <option value="Main Campus">Main Campus</option>
                                <option value="Colombo Center">Colombo Center</option>
                                <option value="Kandy Center">Kandy Center</option>
                                <option value="Galle Center">Galle Center</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-500 mb-1">Forward To</label>
                        <select id="refferedTo" required onchange="toggleOtherRecipient()"
                            class="w-full border p-2 rounded text-sm outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="">Select Recipient...</option>
                            <option value="other" class="font-bold text-blue-600">Other (Specify...)</option>
                        </select>
                        <input type="text" id="forwardedOther" placeholder="Enter recipient name/dept..."
                            class="w-full border p-2 rounded text-sm mt-2 hidden outline-none focus:ring-2 focus:ring-blue-500 bg-blue-50 border-blue-200">
                    </div>
                </div>

                <div class="space-y-4">
                    <h3 class="text-xs font-bold text-blue-600 uppercase tracking-wide mb-2">Details & Directives</h3>

                    <div>
                        <label class="block text-xs font-bold text-slate-500 mb-1">Subject</label>
                        <input type="text" id="subject" required
                            class="w-full border p-2 rounded text-sm outline-none focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 mb-1">Letter Date</label>
                            <input type="date" id="letterDate"
                                class="w-full border p-2 rounded text-sm outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 mb-1">Type</label>
                            <select id="mailType"
                                class="w-full border p-2 rounded text-sm outline-none focus:ring-2 focus:ring-blue-500">
                                <option>General</option>
                                <option>Urgent</option>
                                <option>Confidential</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-500 mb-1">Alt Ref (Optional)</label>
                        <input type="text" id="letterNumer"
                            class="w-full border p-2 rounded text-sm outline-none focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-500 mb-1">VC Directive</label>
                        <select id="vcDirective"
                            class="w-full border p-2 rounded text-sm outline-none focus:ring-2 focus:ring-blue-500 bg-slate-50">
                            <option value="">Select Directive...</option>
                            <option value="Approved">Approved</option>
                            <option value="Recommended and forwarded">Recommended and forwarded</option>
                            <option value="Signed">Signed</option>
                            <option value="Not Approved">Not Approved</option>
                            <option value="For your information">For your information</option>
                            <option value="Please discuss">Please discuss</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-500 mb-1">Remarks</label>
                        <textarea id="remarks" rows="2"
                            class="w-full border p-2 rounded text-sm outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                    </div>

                    <div id="adminReceiverCommentBlock"
                        class="hidden bg-yellow-50 p-2 rounded border border-yellow-200 mt-2">
                        <label class="block text-[10px] font-bold text-yellow-800 uppercase mb-1">Receiver's
                            Reply/Comment</label>
                        <div id="adminReceiverComment" class="text-sm text-slate-700 italic"></div>
                    </div>
                </div>

                <div class="md:col-span-2 pt-4 border-t flex justify-end gap-3">
                    <button type="button" onclick="closeModal()"
                        class="px-4 py-2 text-sm bg-slate-100 hover:bg-slate-200 rounded font-bold text-slate-600 transition">Cancel</button>
                    <button type="submit"
                        class="px-5 py-2 text-sm text-white bg-blue-600 hover:bg-blue-700 font-bold rounded shadow-md transition">Save
                        Record</button>
                </div>
            </form>
        </div>
    </div>

    <div id="toast"
        class="fixed top-5 right-5 z-[100] transform transition-all duration-300 translate-x-full opacity-0 bg-green-500 text-white px-6 py-3 rounded-lg shadow-xl flex items-center gap-3">
        <i class="fas fa-check-circle text-xl"></i>
        <span id="toastMsg" class="font-bold text-sm">Success!</span>
    </div>

    <script>
        const USER_ID = <?php echo $userId; ?>;
        const IS_VC = <?php echo $isVC ? 'true' : 'false'; ?>;

        let currentTab = 'received';
        let allMails = [];

        // Pagination state
        let currentPage = 1;
        const limitPerPage = 10;

        document.addEventListener('DOMContentLoaded', () => {
            loadUsers();
            loadMails();
            if (IS_VC) updatePendingBadge();
        });

        // TOAST NOTIFICATION FUNCTION
        function showToast(msg, type = 'success') {
            const toast = document.getElementById('toast');
            const icon = toast.querySelector('i');
            const text = document.getElementById('toastMsg');

            text.innerText = msg;

            if (type === 'error') {
                toast.classList.replace('bg-green-500', 'bg-red-500');
                icon.className = "fas fa-exclamation-circle text-xl";
            } else {
                toast.classList.replace('bg-red-500', 'bg-green-500');
                icon.className = "fas fa-check-circle text-xl";
            }

            // Slide in
            setTimeout(() => toast.classList.remove('translate-x-full', 'opacity-0'), 10);

            // Slide out after 3.5 seconds
            setTimeout(() => toast.classList.add('translate-x-full', 'opacity-0'), 3500);
        }

        function toggleOtherRecipient() {
            const select = document.getElementById('refferedTo');
            const otherInput = document.getElementById('forwardedOther');
            if (select.value === 'other') {
                otherInput.classList.remove('hidden'); otherInput.required = true;
            } else {
                otherInput.classList.add('hidden'); otherInput.required = false; otherInput.value = '';
            }
        }

        function updatePendingBadge() {
            fetch('index.php?action=get_pending_count').then(r => r.json()).then(data => {
                const badge = document.getElementById('pendingBadge');
                if (data.count > 0) { badge.innerText = data.count; badge.classList.remove('hidden'); }
                else { badge.classList.add('hidden'); }
            });
        }

        function switchTab(tab) {
            currentTab = tab;
            currentPage = 1;
            document.getElementById('tab-received').className = tab === 'received' ? "px-6 py-2 rounded-lg text-sm font-semibold transition-all text-blue-600 bg-blue-50 shadow-sm" : "px-6 py-2 rounded-lg text-sm font-semibold transition-all text-slate-500";
            document.getElementById('tab-sent').className = tab === 'sent' ? "px-6 py-2 rounded-lg text-sm font-semibold transition-all text-blue-600 bg-blue-50 shadow-sm" : "px-6 py-2 rounded-lg text-sm font-semibold transition-all text-slate-500";
            loadMails();
        }

        function loadMails() {
            const start = document.getElementById('startDate').value;
            const end = document.getElementById('endDate').value;
            const search = document.getElementById('searchInput').value;

            fetch(`index.php?action=fetch_mails&tab=${currentTab}&startDate=${start}&endDate=${end}&search=${search}&page=${currentPage}&limit=${limitPerPage}`)
                .then(r => r.json()).then(res => {
                    allMails = res.data;
                    renderTable(res.data);
                    renderPagination(res.total, res.page, res.limit);
                    if (IS_VC) updatePendingBadge();
                }).catch(err => {
                    showToast("Failed to load table data.", "error");
                });
        }

        function renderTable(data) {
            const tbody = document.getElementById('mailTableBody');
            tbody.innerHTML = '';
            if (data.length === 0) { tbody.innerHTML = '<tr><td colspan="6" class="p-8 text-center text-slate-400">No mails found.</td></tr>'; return; }

            data.forEach(mail => {
                let statusBadge = mail.action === 'Pending' ? 'bg-yellow-100 text-yellow-700' : (mail.action === 'Read' ? 'bg-blue-100 text-blue-700' : 'bg-green-100 text-green-700');
                let actions = '';

                if (currentTab === 'received') {
                    actions = `
                        <div class="flex flex-col gap-1 items-end">
                            <select onchange="updateStatus(${mail.id}, this.value)" class="text-[11px] border rounded p-1 mb-1 outline-none">
                                <option value="Pending" ${mail.action == 'Pending' ? 'selected' : ''}>Pending</option>
                                <option value="Read" ${mail.action == 'Read' ? 'selected' : ''}>Mark Read</option>
                                <option value="Action Taken" ${mail.action == 'Action Taken' ? 'selected' : ''}>Action Taken</option>
                            </select>
                            <button onclick="openViewModal(${mail.id})" class="text-[11px] bg-blue-50 text-blue-600 px-2 py-1 rounded font-bold hover:bg-blue-100 transition"><i class="fas fa-eye"></i> View/Reply</button>
                        </div>
                    `;
                } else if (IS_VC) {
                    actions = `
                        <div class="flex gap-2 justify-end">
                            <button onclick="openEditModal(${mail.id})" class="text-blue-500 hover:text-blue-700 text-xs font-bold bg-blue-50 hover:bg-blue-100 px-2 py-1 rounded transition">Edit</button>
                            <button onclick="deleteMail(${mail.id})" class="text-red-500 hover:text-red-700 text-xs font-bold bg-red-50 hover:bg-red-100 px-2 py-1 rounded transition">Delete</button>
                        </div>
                    `;
                }

                let partnerDisplay = currentTab === 'sent'
                    ? `To: <span class="font-bold text-slate-700">${mail.refferedTo === null ? mail.forwarded_other : mail.receiver_name}</span>`
                    : `Via: <span class="font-bold text-slate-700">${mail.registrar_name}</span>`;

                let commentIcon = (IS_VC && mail.receiver_comment) ? `<i class="fas fa-comment-dots text-yellow-500 ml-2" title="Receiver added a reply"></i>` : '';

                tbody.innerHTML += `
                <tr class="hover:bg-slate-50 border-b">
                    <td class="px-6 py-4"><div class="font-bold text-slate-700">${mail.recievedDate}</div><div class="text-[10px] text-slate-400 mt-1">L. Date: ${mail.letterDate || '-'}</div></td>
                    <td class="px-6 py-4">
                        <div class="text-xs bg-slate-100 px-2 py-1 rounded inline-block border font-mono text-slate-600">${mail.letterNo}</div>
                        <div class="text-[10px] font-bold text-slate-500 mt-1">${mail.center || '-'}</div>
                    </td>
                    <td class="px-6 py-4"><div class="font-semibold text-blue-600 mb-1">${mail.subject} ${commentIcon}</div>
                        ${mail.vcDirective ? `<span class="bg-purple-100 text-purple-700 text-[10px] px-2 py-0.5 rounded font-bold">${mail.vcDirective}</span>` : ''}
                    </td>
                    <td class="px-6 py-4 text-xs"><span class="text-slate-500 mt-1 inline-block">${partnerDisplay}</span></td>
                    <td class="px-6 py-4 text-center"><span class="${statusBadge} px-2.5 py-1 rounded-full text-[11px] font-bold">${mail.action}</span></td>
                    <td class="px-6 py-4 text-right">${actions}</td>
                </tr>`;
            });
        }

        function renderPagination(total, page, limit) {
            const totalPages = Math.ceil(total / limit);
            const startItem = (page - 1) * limit + 1;
            const endItem = Math.min(page * limit, total);

            document.getElementById('paginationInfo').innerText = total == 0 ? "Showing 0 entries" : `Showing ${startItem} to ${endItem} of ${total} entries`;

            let html = '';
            if (totalPages > 1) {
                if (page > 1) html += `<button onclick="goToPage(${page - 1})" class="px-2 py-1 bg-white border rounded text-slate-600 hover:bg-slate-50">Prev</button>`;
                for (let i = 1; i <= totalPages; i++) {
                    let active = (i === page) ? 'bg-blue-600 text-white font-bold' : 'bg-white text-slate-600 hover:bg-slate-50';
                    html += `<button onclick="goToPage(${i})" class="px-3 py-1 border rounded ${active}">${i}</button>`;
                }
                if (page < totalPages) html += `<button onclick="goToPage(${page + 1})" class="px-2 py-1 bg-white border rounded text-slate-600 hover:bg-slate-50">Next</button>`;
            }
            document.getElementById('paginationControls').innerHTML = html;
        }

        function goToPage(p) { currentPage = p; loadMails(); }

        // EXPORT PDF (Admin)
        function exportToPDF() {
            const start = document.getElementById('startDate').value;
            const end = document.getElementById('endDate').value;
            const search = document.getElementById('searchInput').value;

            fetch(`index.php?action=fetch_mails&tab=sent&startDate=${start}&endDate=${end}&search=${search}&limit=all`)
                .then(r => r.json()).then(res => {
                    const data = res.data;
                    if (data.length === 0) {
                        showToast("No data to export", "error");
                        return;
                    }

                    const { jsPDF } = window.jspdf;
                    const doc = new jsPDF('landscape');

                    doc.setFontSize(14);
                    doc.text("Mail Management System - Report", 14, 15);
                    doc.setFontSize(10);
                    doc.text(`Date Range: ${start || 'All'} to ${end || 'All'}`, 14, 22);

                    const tableData = data.map(m => [
                        m.recievedDate,
                        m.letterNo,
                        m.center || '-',
                        m.subject,
                        (m.refferedTo === null ? m.forwarded_other : m.receiver_name),
                        m.vcDirective || '-',
                        m.action
                    ]);

                    doc.autoTable({
                        startY: 28,
                        head: [['Rec Date', 'Ref No', 'Center', 'Subject', 'Forwarded To', 'Directive', 'Status']],
                        body: tableData,
                        theme: 'grid',
                        headStyles: { fillColor: [37, 99, 235] },
                        styles: { fontSize: 8 }
                    });

                    doc.save(`Mail_Report_${new Date().toISOString().split('T')[0]}.pdf`);
                    showToast("PDF Exported successfully!");
                });
        }

        // VIEW MODAL (Receiver)
        function openViewModal(id) {
            const mail = allMails.find(m => m.id == id);
            if (!mail) return;
            document.getElementById('v_mailId').value = mail.id;
            document.getElementById('v_letterNo').innerText = mail.letterNo;
            document.getElementById('v_center').innerText = mail.center || 'N/A';
            document.getElementById('v_date').innerText = mail.recievedDate;
            document.getElementById('v_subject').innerText = mail.subject;
            document.getElementById('v_directive').innerText = mail.vcDirective || 'None';
            document.getElementById('v_remarks').innerText = mail.remarks || 'None';
            document.getElementById('v_comment').value = mail.receiver_comment || '';
            document.getElementById('viewModal').classList.remove('hidden');
        }
        function closeViewModal() { document.getElementById('viewModal').classList.add('hidden'); }
        function saveReceiverComment(e) {
            e.preventDefault();
            const id = document.getElementById('v_mailId').value;
            const comment = document.getElementById('v_comment').value;
            fetch('index.php?action=add_comment', { method: 'POST', body: JSON.stringify({ id, comment }) }).then(() => {
                closeViewModal(); loadMails();
                showToast("Reply saved successfully!");
            });
        }

        // PASSWORD MODAL
        function openPasswordModal() { document.getElementById('passwordModal').classList.remove('hidden'); document.getElementById('newPassword').value = ''; }
        function closePasswordModal() { document.getElementById('passwordModal').classList.add('hidden'); }
        function updatePassword(e) {
            e.preventDefault();
            const pass = document.getElementById('newPassword').value;
            fetch('index.php?action=update_password', { method: 'POST', body: JSON.stringify({ password: pass }) }).then(() => {
                closePasswordModal();
                showToast("Password updated successfully!");
            });
        }

        // ACCESS CONTROL MODAL
        function openAccessModal() {
            document.getElementById('accessModal').classList.remove('hidden');
            fetch('index.php?action=get_pending_users').then(r => r.json()).then(data => {
                const list = document.getElementById('pendingUserList');
                list.innerHTML = '';
                if (data.length === 0) list.innerHTML = '<p class="text-gray-400 text-center italic">No pending requests.</p>';
                data.forEach(u => {
                    list.innerHTML += `<div class="flex justify-between items-center bg-gray-50 p-3 rounded border"><div><div class="font-bold text-sm">${u.name}</div><div class="text-xs text-gray-500">${u.email} - ${u.department}</div></div><button onclick="approveUser(${u.id})" class="bg-green-500 hover:bg-green-600 text-white font-bold text-xs px-3 py-1.5 rounded shadow">Approve</button></div>`;
                });
            });
        }
        function closeAccessModal() { document.getElementById('accessModal').classList.add('hidden'); updatePendingBadge(); }
        function approveUser(id) { fetch('index.php?action=approve_user', { method: 'POST', body: JSON.stringify({ id }) }).then(() => { openAccessModal(); updatePendingBadge(); showToast("User Approved!"); }); }

        // BASIC ACTIONS
        function updateStatus(id, status) {
            fetch('index.php?action=update_status', { method: 'POST', body: JSON.stringify({ id, action: status }) })
                .then(() => { loadMails(); showToast("Status Updated!"); });
        }

        function deleteMail(id) {
            if (!confirm("Are you sure you want to permanently delete this record?")) return;
            fetch('index.php?action=delete_mail', { method: 'POST', body: JSON.stringify({ id }) })
                .then(() => { loadMails(); showToast("Mail deleted successfully."); });
        }

        // MAIN SUBMIT LOGIC 
        function submitMail(e) {
            e.preventDefault();
            const isEdit = document.getElementById('editMailId').value !== '';
            const action = isEdit ? 'edit_mail' : 'add_mail';
            const payload = {};

            ['letterNo', 'recievedDate', 'subject', 'letterDate', 'letterNumer', 'vcDirective', 'refferedTo', 'forwardedOther', 'remarks', 'mailType', 'center'].forEach(f => {
                if (document.getElementById(f)) payload[f] = document.getElementById(f).value;
            });

            if (isEdit) payload['id'] = document.getElementById('editMailId').value;

            fetch(`index.php?action=${action}`, {
                method: 'POST',
                body: JSON.stringify(payload)
            })
                .then(async r => {
                    const text = await r.text();
                    try {
                        return JSON.parse(text);
                    } catch (err) {
                        console.error("Backend Error:", text);
                        throw new Error("Database error. Did you remove the sender column?");
                    }
                })
                .then(res => {
                    if (res.success) {
                        closeModal();
                        loadMails();
                        showToast(isEdit ? "Mail updated successfully!" : "Mail saved successfully!");
                    } else {
                        showToast(res.error || 'Server rejected the entry.', "error");
                    }
                })
                .catch(err => {
                    showToast(err.message, "error");
                });
        }

        // LOADERS & MODAL UTILS
        function loadUsers() {
            fetch('index.php?action=get_users').then(r => r.json()).then(data => {
                const sel = document.getElementById('refferedTo');
                let optionsHtml = '<option value="">Select Recipient...</option>';
                data.forEach(u => optionsHtml += `<option value="${u.id}">${u.name} (${u.department})</option>`);
                optionsHtml += '<option value="other" class="font-bold text-blue-600">Other (Specify...)</option>';
                sel.innerHTML = optionsHtml;
            });
        }

        function openModal() {
            document.getElementById('mailModal').classList.remove('hidden');
            document.getElementById('mailForm').reset();
            document.getElementById('editMailId').value = '';
            document.getElementById('modalTitle').innerText = "Add New Mail";
            document.getElementById('adminReceiverCommentBlock').classList.add('hidden');

            toggleOtherRecipient();
            fetch('index.php?action=get_next_letter_no').then(r => r.json()).then(data => {
                document.getElementById('letterNo').value = data.letterNo;
            });
        }

        function openEditModal(id) {
            const mail = allMails.find(m => m.id == id);
            if (!mail) return;

            document.getElementById('mailModal').classList.remove('hidden');
            document.getElementById('modalTitle').innerText = "Edit Mail";
            document.getElementById('editMailId').value = mail.id;

            ['letterNo', 'recievedDate', 'subject', 'letterDate', 'letterNumer', 'vcDirective', 'remarks', 'mailType', 'center'].forEach(f => {
                if (document.getElementById(f)) document.getElementById(f).value = mail[f] || '';
            });

            const commentBlock = document.getElementById('adminReceiverCommentBlock');
            if (mail.receiver_comment) {
                commentBlock.classList.remove('hidden');
                document.getElementById('adminReceiverComment').innerText = mail.receiver_comment;
            } else {
                commentBlock.classList.add('hidden');
            }

            const refSelect = document.getElementById('refferedTo');
            if (mail.refferedTo === null && mail.forwarded_other) {
                refSelect.value = 'other'; document.getElementById('forwardedOther').value = mail.forwarded_other;
            } else {
                refSelect.value = mail.refferedTo; document.getElementById('forwardedOther').value = '';
            }
            toggleOtherRecipient();
        }

        function closeModal() { document.getElementById('mailModal').classList.add('hidden'); }
        function clearDates() { document.getElementById('startDate').value = ''; document.getElementById('endDate').value = ''; loadMails(); }
    </script>
</body>

</html>