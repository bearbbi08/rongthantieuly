package com.beemobi.rongthanonline.server;

import com.beemobi.rongthanonline.data.GiftCodeData;
import com.beemobi.rongthanonline.entity.player.Player;
import com.beemobi.rongthanonline.entity.player.PlayerManager;
import com.beemobi.rongthanonline.entity.player.json.ItemGiftInfo;
import com.beemobi.rongthanonline.gift.GiftCodeManager;
import com.beemobi.rongthanonline.item.Item;
import com.beemobi.rongthanonline.item.ItemManager;
import com.beemobi.rongthanonline.item.ItemOption;
import com.beemobi.rongthanonline.item.ItemOptionTemplate;
import com.beemobi.rongthanonline.item.ItemTemplate;
import com.beemobi.rongthanonline.item.ItemType;
import com.beemobi.rongthanonline.map.MapManager;
import com.beemobi.rongthanonline.network.SessionManager;
import com.beemobi.rongthanonline.repository.GameRepository;
import com.beemobi.rongthanonline.util.Utils;
import org.apache.log4j.AppenderSkeleton;
import org.apache.log4j.ConsoleAppender;
import org.apache.log4j.Logger;
import org.apache.log4j.spi.LoggingEvent;

import javax.swing.*;
import javax.swing.border.EmptyBorder;
import javax.swing.event.DocumentEvent;
import javax.swing.event.DocumentListener;
import javax.swing.table.DefaultTableCellRenderer;
import javax.swing.table.DefaultTableModel;
import javax.swing.table.TableRowSorter;
import javax.swing.text.DefaultCaret;
import java.awt.*;
import java.awt.event.MouseAdapter;
import java.awt.event.MouseEvent;
import java.awt.event.WindowAdapter;
import java.awt.event.WindowEvent;
import java.io.IOException;
import java.io.OutputStream;
import java.io.PrintStream;
import java.lang.management.ManagementFactory;
import java.sql.Timestamp;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.List;
import java.util.Locale;
import java.util.Vector;
import java.util.concurrent.CompletableFuture;

public class ServerGUI extends JFrame {
    private static final Logger logger = Logger.getLogger(ServerGUI.class);

    private static final Color BACKGROUND = new Color(11, 17, 27);
    private static final Color SURFACE = new Color(24, 34, 49);
    private static final Color SURFACE_ALT = new Color(31, 44, 62);
    private static final Color BORDER = new Color(51, 65, 85);
    private static final Color PRIMARY = new Color(59, 130, 246);
    private static final Color SUCCESS = new Color(34, 197, 94);
    private static final Color WARNING = new Color(245, 158, 11);
    private static final Color DANGER = new Color(239, 68, 68);
    private static final Color TEXT = new Color(226, 232, 240);
    private static final Color MUTED = new Color(148, 163, 184);

    private final long startTime = System.currentTimeMillis();
    private final JLabel statusLabel = new JLabel("Đang khởi động...");
    private final JTextArea logArea = new JTextArea();
    private final JTextField searchField = new JTextField();
    private final DefaultTableModel playerTableModel;
    private final JTable playerTable;
    private final TableRowSorter<DefaultTableModel> playerSorter;
    private final DefaultTableModel itemTableModel;
    private final JTable itemTable;
    private final TableRowSorter<DefaultTableModel> itemSorter;
    private final JTextField itemSearchField = new JTextField();
    private final DefaultTableModel optionTableModel;
    private final JTable optionTable;
    private final TableRowSorter<DefaultTableModel> optionSorter;
    private final JTextField optionSearchField = new JTextField();
    private final JTextField itemQuantityField = new JTextField("1");
    private final JTextField itemExpiryField = new JTextField("0");
    private final JCheckBox itemLockCheck = new JCheckBox("Khóa vật phẩm", true);
    private final JCheckBox defaultOptionCheck = new JCheckBox("Lấy chỉ số mặc định", true);
    private final List<ItemGiftInfo> giftRewards = new ArrayList<>();
    private final DefaultTableModel giftRewardTableModel;
    private final JTable giftRewardTable;
    private final DefaultTableModel giftCodeTableModel;
    private final JTable giftCodeTable;
    private final java.util.Map<String, JLabel> statValues = new java.util.HashMap<>();
    private Timer refreshTimer;

    public ServerGUI() {
        String[] columns = {"ID", "Nhân vật", "IP", "Cấp", "Sức mạnh", "Map / Khu", "Xu", "Kim cương", "Ruby"};
        playerTableModel = new DefaultTableModel(columns, 0) {
            @Override
            public boolean isCellEditable(int row, int column) {
                return false;
            }
        };
        playerTable = new JTable(playerTableModel);
        playerSorter = new TableRowSorter<>(playerTableModel);

        itemTableModel = new DefaultTableModel(new String[]{"ID", "Tên vật phẩm", "Loại", "Giới tính", "Cấp", "Xếp chồng"}, 0) {
            public boolean isCellEditable(int row, int column) { return false; }
        };
        itemTable = new JTable(itemTableModel);
        itemSorter = new TableRowSorter<>(itemTableModel);

        optionTableModel = new DefaultTableModel(new Object[]{"Chọn", "ID", "Tên chỉ số", "Giá trị"}, 0) {
            @Override
            public Class<?> getColumnClass(int columnIndex) {
                return columnIndex == 0 ? Boolean.class : (columnIndex == 1 || columnIndex == 3 ? Integer.class : String.class);
            }

            @Override
            public boolean isCellEditable(int row, int column) {
                return column == 0 || column == 3;
            }
        };
        optionTable = new JTable(optionTableModel);
        optionSorter = new TableRowSorter<>(optionTableModel);

        giftRewardTableModel = new DefaultTableModel(
                new String[]{"ID", "Vật phẩm", "Số lượng", "Khóa", "Hạn", "Chỉ số"}, 0) {
            public boolean isCellEditable(int row, int column) { return false; }
        };
        giftRewardTable = new JTable(giftRewardTableModel);
        giftCodeTableModel = new DefaultTableModel(
                new String[]{"ID", "Mã", "Quà", "Cấp", "Nhiệm vụ", "Năng động", "Hết hạn", "Server"}, 0) {
            public boolean isCellEditable(int row, int column) { return false; }
        };
        giftCodeTable = new JTable(giftCodeTableModel);
        buildWindow();
        redirectLogs();
        startRefreshTimer();
    }

    private void buildWindow() {
        setTitle("Rồng Thần Online - Panel quản lý máy chủ");
        setMinimumSize(new Dimension(1180, 760));
        setSize(1280, 820);
        setLocationRelativeTo(null);
        setDefaultCloseOperation(WindowConstants.DO_NOTHING_ON_CLOSE);
        getContentPane().setBackground(BACKGROUND);
        setLayout(new BorderLayout());

        add(createSidebar(), BorderLayout.WEST);
        add(createMainContent(), BorderLayout.CENTER);
        addWindowListener(new WindowAdapter() {
            @Override
            public void windowClosing(WindowEvent e) {
                confirmShutdown();
            }
        });
    }

    private JPanel createSidebar() {
        JPanel sidebar = panel(new BorderLayout());
        sidebar.setPreferredSize(new Dimension(230, 0));
        sidebar.setBorder(BorderFactory.createMatteBorder(0, 0, 0, 1, BORDER));

        JPanel brand = panel();
        brand.setLayout(new BoxLayout(brand, BoxLayout.Y_AXIS));
        brand.setBorder(new EmptyBorder(22, 18, 18, 18));
        JLabel title = label("RỒNG THẦN ONLINE", 17, Font.BOLD, TEXT);
        JLabel subtitle = label("SERVER CONTROL PANEL", 11, Font.PLAIN, MUTED);
        title.setAlignmentX(Component.LEFT_ALIGNMENT);
        subtitle.setAlignmentX(Component.LEFT_ALIGNMENT);
        brand.add(title);
        brand.add(Box.createVerticalStrut(4));
        brand.add(subtitle);
        sidebar.add(brand, BorderLayout.NORTH);

        JPanel actions = panel();
        actions.setLayout(new BoxLayout(actions, BoxLayout.Y_AXIS));
        actions.setBorder(new EmptyBorder(8, 14, 8, 14));
        actions.add(sidebarButton("Lưu dữ liệu", PRIMARY, e -> saveServerData()));
        actions.add(sidebarButton("Thông báo server", SURFACE_ALT, e -> broadcastMessage()));
        actions.add(sidebarButton("Bảo trì máy chủ", WARNING, e -> scheduleMaintenance()));
        actions.add(sidebarButton("Kick tất cả", DANGER, e -> kickAllPlayers()));
        actions.add(sidebarButton("Làm mới", SURFACE_ALT, e -> refreshData()));
        actions.add(Box.createVerticalStrut(18));
        actions.add(sectionLabel("NGƯỜI CHƠI ĐÃ CHỌN"));
        actions.add(sidebarButton("Cộng tài sản", SUCCESS, e -> addCurrency()));
        actions.add(sidebarButton("Khóa đăng nhập", WARNING, e -> lockSelectedPlayer()));
        actions.add(sidebarButton("Kick người chơi", DANGER, e -> kickSelectedPlayer()));
        actions.add(Box.createVerticalGlue());
        actions.add(sidebarButton("Tắt server", DANGER, e -> confirmShutdown()));
        sidebar.add(actions, BorderLayout.CENTER);

        JPanel footer = panel(new BorderLayout());
        footer.setBorder(new EmptyBorder(12, 16, 16, 16));
        statusLabel.setForeground(SUCCESS);
        statusLabel.setFont(new Font("Segoe UI", Font.BOLD, 12));
        footer.add(statusLabel, BorderLayout.CENTER);
        sidebar.add(footer, BorderLayout.SOUTH);
        return sidebar;
    }

    private JPanel createMainContent() {
        JPanel main = panel(new BorderLayout(0, 12));
        main.setBorder(new EmptyBorder(16, 16, 16, 16));
        main.add(createStatsPanel(), BorderLayout.NORTH);

        JTabbedPane tabs = new JTabbedPane();
        tabs.setFont(new Font("Segoe UI", Font.BOLD, 13));
        tabs.addTab("Người chơi", createPlayersPanel());
        tabs.addTab("Buff vật phẩm", createItemGrantPanel());
        tabs.addTab("Gift Code", createGiftCodePanel());
        JSplitPane splitPane = new JSplitPane(JSplitPane.VERTICAL_SPLIT, tabs, createLogPanel());
        splitPane.setBorder(null);
        splitPane.setDividerSize(7);
        splitPane.setResizeWeight(0.65);
        splitPane.setBackground(BACKGROUND);
        main.add(splitPane, BorderLayout.CENTER);
        SwingUtilities.invokeLater(() -> splitPane.setDividerLocation(0.65));
        return main;
    }

    private JPanel createStatsPanel() {
        JPanel wrapper = panel(new BorderLayout(0, 10));
        JPanel heading = panel(new BorderLayout());
        JLabel title = label("Tổng quan máy chủ", 21, Font.BOLD, TEXT);
        JLabel port = label("Game: 1707  •  Web/API: 707", 12, Font.PLAIN, MUTED);
        heading.add(title, BorderLayout.WEST);
        heading.add(port, BorderLayout.EAST);
        wrapper.add(heading, BorderLayout.NORTH);

        JPanel grid = panel(new GridLayout(2, 4, 10, 10));
        grid.add(statCard("online", "Người chơi online", "0", SUCCESS));
        grid.add(statCard("sessions", "Session kết nối", "0", PRIMARY));
        grid.add(statCard("accounts", "Tài khoản / Nhân vật", "0 / 0", PRIMARY));
        grid.add(statCard("maps", "Map đang nạp", "0", WARNING));
        grid.add(statCard("ram", "RAM JVM", "0 MB", PRIMARY));
        grid.add(statCard("cpu", "CPU tiến trình", "0%", SUCCESS));
        grid.add(statCard("uptime", "Uptime server", "00:00:00", WARNING));
        grid.add(statCard("maintenance", "Trạng thái", "Đang khởi động", SUCCESS));
        wrapper.add(grid, BorderLayout.CENTER);
        return wrapper;
    }

    private JPanel createItemGrantPanel() {
        JPanel wrapper = panel(new BorderLayout(10, 10));
        wrapper.setBorder(new EmptyBorder(6, 0, 0, 0));

        JPanel itemPanel = panel(new BorderLayout(0, 7));
        JPanel itemHeader = panel(new BorderLayout(8, 0));
        itemHeader.add(label("Tất cả vật phẩm trong game", 15, Font.BOLD, TEXT), BorderLayout.WEST);
        styleTextField(itemSearchField);
        itemSearchField.setPreferredSize(new Dimension(330, 32));
        itemSearchField.setToolTipText("Nhập ID hoặc tên, ví dụ: 0, găng, vũ khí, ngọc rồng");
        addFilterListener(itemSearchField, this::applyItemFilter);
        itemHeader.add(itemSearchField, BorderLayout.EAST);
        itemPanel.add(itemHeader, BorderLayout.NORTH);
        styleAdminTable(itemTable);
        itemTable.setRowSorter(itemSorter);
        itemTable.setSelectionMode(ListSelectionModel.SINGLE_SELECTION);
        itemTable.getSelectionModel().addListSelectionListener(e -> {
            if (!e.getValueIsAdjusting()) {
                loadDefaultOptionsForSelectedItem();
            }
        });
        itemPanel.add(new JScrollPane(itemTable), BorderLayout.CENTER);

        JPanel optionPanel = panel(new BorderLayout(0, 7));
        JPanel optionHeader = panel(new BorderLayout(8, 0));
        optionHeader.add(label("Chọn chỉ số cho vật phẩm", 15, Font.BOLD, TEXT), BorderLayout.WEST);
        styleTextField(optionSearchField);
        optionSearchField.setPreferredSize(new Dimension(330, 32));
        optionSearchField.setToolTipText("Tìm ID hoặc tên chỉ số");
        addFilterListener(optionSearchField, this::applyOptionFilter);
        optionHeader.add(optionSearchField, BorderLayout.EAST);
        optionPanel.add(optionHeader, BorderLayout.NORTH);
        styleAdminTable(optionTable);
        optionTable.setRowSorter(optionSorter);
        optionTable.getColumnModel().getColumn(0).setMaxWidth(55);
        optionTable.getColumnModel().getColumn(1).setMaxWidth(65);
        optionTable.getColumnModel().getColumn(3).setMaxWidth(90);
        optionPanel.add(new JScrollPane(optionTable), BorderLayout.CENTER);

        JSplitPane split = new JSplitPane(JSplitPane.HORIZONTAL_SPLIT, itemPanel, optionPanel);
        split.setResizeWeight(0.55);
        split.setDividerSize(7);
        split.setBorder(null);
        wrapper.add(split, BorderLayout.CENTER);

        JPanel controls = panel(new FlowLayout(FlowLayout.LEFT, 9, 5));
        controls.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(BORDER), new EmptyBorder(5, 7, 5, 7)));
        controls.add(label("Số lượng:", 12, Font.BOLD, TEXT));
        itemQuantityField.setPreferredSize(new Dimension(80, 30));
        styleTextField(itemQuantityField);
        controls.add(itemQuantityField);
        controls.add(label("Hạn ngày (0=vĩnh viễn):", 12, Font.BOLD, TEXT));
        itemExpiryField.setPreferredSize(new Dimension(65, 30));
        styleTextField(itemExpiryField);
        controls.add(itemExpiryField);
        styleCheckBox(itemLockCheck);
        styleCheckBox(defaultOptionCheck);
        controls.add(itemLockCheck);
        controls.add(defaultOptionCheck);
        JButton grant = compactButton("BUFF CHO NGƯỜI CHƠI ĐÃ CHỌN", SUCCESS);
        grant.addActionListener(e -> grantSelectedItem());
        controls.add(grant);
        JButton addGift = compactButton("THÊM VÀO GIFT CODE", PRIMARY);
        addGift.addActionListener(e -> addSelectedItemToGift());
        controls.add(addGift);
        wrapper.add(controls, BorderLayout.SOUTH);
        return wrapper;
    }

    private JPanel createGiftCodePanel() {
        JPanel wrapper = panel(new BorderLayout(10, 10));
        wrapper.setBorder(new EmptyBorder(6, 0, 0, 0));

        JTextField codeField = new JTextField();
        JTextField daysField = new JTextField("30");
        JTextField levelField = new JTextField("0");
        JTextField taskField = new JTextField("0");
        JTextField activeField = new JTextField("0");
        JComboBox<String> serverBox = new JComboBox<>(new String[]{"Server hiện tại", "Tất cả server"});
        JPanel form = panel(new FlowLayout(FlowLayout.LEFT, 8, 5));
        form.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(BORDER), new EmptyBorder(6, 8, 6, 8)));
        addLabeledField(form, "Mã:", codeField, 145);
        addLabeledField(form, "Hạn (ngày):", daysField, 60);
        addLabeledField(form, "Cấp:", levelField, 50);
        addLabeledField(form, "NV:", taskField, 50);
        addLabeledField(form, "Năng động:", activeField, 60);
        serverBox.setPreferredSize(new Dimension(130, 30));
        form.add(serverBox);
        JButton create = compactButton("TẠO GIFT CODE", SUCCESS);
        create.addActionListener(e -> createGiftCode(codeField, daysField, levelField, taskField, activeField, serverBox));
        form.add(create);
        JButton clearRewards = compactButton("XÓA DANH SÁCH QUÀ", DANGER);
        clearRewards.addActionListener(e -> {
            giftRewards.clear();
            refreshGiftRewardTable();
        });
        form.add(clearRewards);
        wrapper.add(form, BorderLayout.NORTH);

        styleAdminTable(giftRewardTable);
        styleAdminTable(giftCodeTable);
        giftRewardTable.setSelectionMode(ListSelectionModel.SINGLE_SELECTION);
        JPopupMenu rewardMenu = new JPopupMenu();
        JMenuItem removeReward = new JMenuItem("Xóa quà đã chọn");
        removeReward.addActionListener(e -> removeSelectedGiftReward());
        rewardMenu.add(removeReward);
        giftRewardTable.setComponentPopupMenu(rewardMenu);

        JPanel rewards = panel(new BorderLayout(0, 5));
        rewards.add(label("Quà trong mã (thêm từ tab Buff vật phẩm)", 14, Font.BOLD, TEXT), BorderLayout.NORTH);
        rewards.add(new JScrollPane(giftRewardTable), BorderLayout.CENTER);
        JPanel codes = panel(new BorderLayout(0, 5));
        JPanel codeHeader = panel(new BorderLayout());
        codeHeader.add(label("Gift Code đang có trong cơ sở dữ liệu", 14, Font.BOLD, TEXT), BorderLayout.WEST);
        JButton refresh = compactButton("Làm mới", SURFACE_ALT);
        refresh.addActionListener(e -> refreshGiftCodeTable());
        codeHeader.add(refresh, BorderLayout.EAST);
        codes.add(codeHeader, BorderLayout.NORTH);
        codes.add(new JScrollPane(giftCodeTable), BorderLayout.CENTER);

        JSplitPane split = new JSplitPane(JSplitPane.VERTICAL_SPLIT, rewards, codes);
        split.setResizeWeight(0.42);
        split.setDividerSize(7);
        split.setBorder(null);
        wrapper.add(split, BorderLayout.CENTER);
        return wrapper;
    }

    private JPanel statCard(String key, String caption, String initialValue, Color accent) {
        JPanel card = new JPanel(new BorderLayout());
        card.setBackground(SURFACE);
        card.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createMatteBorder(0, 4, 0, 0, accent),
                new EmptyBorder(12, 14, 12, 14)));
        JLabel captionLabel = label(caption, 12, Font.PLAIN, MUTED);
        JLabel valueLabel = label(initialValue, 22, Font.BOLD, TEXT);
        statValues.put(key, valueLabel);
        card.add(captionLabel, BorderLayout.NORTH);
        card.add(valueLabel, BorderLayout.CENTER);
        return card;
    }

    private JPanel createPlayersPanel() {
        JPanel wrapper = panel(new BorderLayout(0, 8));
        wrapper.setBorder(new EmptyBorder(4, 0, 0, 0));

        JPanel header = panel(new BorderLayout(10, 0));
        header.add(label("Người chơi trực tuyến", 16, Font.BOLD, TEXT), BorderLayout.WEST);
        searchField.setPreferredSize(new Dimension(270, 32));
        searchField.setToolTipText("Tìm theo tên, IP hoặc map");
        styleTextField(searchField);
        searchField.getDocument().addDocumentListener(new DocumentListener() {
            public void insertUpdate(DocumentEvent e) { applyPlayerFilter(); }
            public void removeUpdate(DocumentEvent e) { applyPlayerFilter(); }
            public void changedUpdate(DocumentEvent e) { applyPlayerFilter(); }
        });
        header.add(searchField, BorderLayout.EAST);
        wrapper.add(header, BorderLayout.NORTH);

        playerTable.setRowSorter(playerSorter);
        playerTable.setRowHeight(30);
        playerTable.setFont(new Font("Segoe UI", Font.PLAIN, 13));
        playerTable.setForeground(TEXT);
        playerTable.setBackground(SURFACE);
        playerTable.setSelectionBackground(new Color(37, 99, 235));
        playerTable.setSelectionForeground(Color.WHITE);
        playerTable.setGridColor(BORDER);
        playerTable.setShowVerticalLines(false);
        playerTable.getTableHeader().setBackground(SURFACE_ALT);
        playerTable.getTableHeader().setForeground(TEXT);
        playerTable.getTableHeader().setFont(new Font("Segoe UI", Font.BOLD, 12));
        playerTable.setDefaultRenderer(Object.class, new DefaultTableCellRenderer() {
            @Override
            public Component getTableCellRendererComponent(JTable table, Object value, boolean selected,
                                                           boolean focused, int row, int column) {
                Component c = super.getTableCellRendererComponent(table, value, selected, focused, row, column);
                if (!selected) {
                    c.setBackground(row % 2 == 0 ? SURFACE : new Color(28, 39, 55));
                    c.setForeground(TEXT);
                }
                setBorder(new EmptyBorder(0, 8, 0, 8));
                return c;
            }
        });
        playerTable.addMouseListener(new MouseAdapter() {
            @Override
            public void mouseClicked(MouseEvent e) {
                if (e.getClickCount() == 2 && SwingUtilities.isLeftMouseButton(e)) {
                    showSelectedPlayerInfo();
                }
            }
        });

        JPopupMenu menu = new JPopupMenu();
        JMenuItem info = new JMenuItem("Xem thông tin");
        info.addActionListener(e -> showSelectedPlayerInfo());
        JMenuItem addMoney = new JMenuItem("Cộng tài sản");
        addMoney.addActionListener(e -> addCurrency());
        JMenuItem lock = new JMenuItem("Khóa đăng nhập");
        lock.addActionListener(e -> lockSelectedPlayer());
        JMenuItem kick = new JMenuItem("Kick");
        kick.addActionListener(e -> kickSelectedPlayer());
        menu.add(info);
        menu.add(addMoney);
        menu.add(lock);
        menu.addSeparator();
        menu.add(kick);
        playerTable.setComponentPopupMenu(menu);

        JScrollPane scroll = new JScrollPane(playerTable);
        scroll.setBorder(BorderFactory.createLineBorder(BORDER));
        scroll.getViewport().setBackground(SURFACE);
        wrapper.add(scroll, BorderLayout.CENTER);
        return wrapper;
    }

    private JPanel createLogPanel() {
        JPanel wrapper = panel(new BorderLayout(0, 8));
        JPanel header = panel(new BorderLayout());
        header.add(label("Nhật ký server", 15, Font.BOLD, TEXT), BorderLayout.WEST);
        JButton clear = compactButton("Xóa log", SURFACE_ALT);
        clear.addActionListener(e -> logArea.setText(""));
        header.add(clear, BorderLayout.EAST);
        wrapper.add(header, BorderLayout.NORTH);

        logArea.setEditable(false);
        logArea.setLineWrap(true);
        logArea.setWrapStyleWord(true);
        logArea.setBackground(new Color(5, 10, 18));
        logArea.setForeground(new Color(134, 239, 172));
        logArea.setFont(new Font("Consolas", Font.PLAIN, 12));
        logArea.setBorder(new EmptyBorder(8, 10, 8, 10));
        DefaultCaret caret = (DefaultCaret) logArea.getCaret();
        caret.setUpdatePolicy(DefaultCaret.ALWAYS_UPDATE);
        JScrollPane scroll = new JScrollPane(logArea);
        scroll.setBorder(BorderFactory.createLineBorder(BORDER));
        wrapper.add(scroll, BorderLayout.CENTER);
        return wrapper;
    }

    private void startRefreshTimer() {
        refreshTimer = new Timer(2000, e -> refreshData());
        refreshTimer.setInitialDelay(1200);
        refreshTimer.start();
    }

    private void refreshData() {
        try {
            Server server = Server.getInstance();
            if (ItemManager.getInstance().itemTemplates != null && itemTableModel.getRowCount() == 0) {
                refreshItemAndOptionTables();
            }
            if (GameRepository.getInstance().giftCodeData != null && giftCodeTableModel.getRowCount() == 0) {
                refreshGiftCodeTable();
            }
            int online = PlayerManager.getInstance().getCountPlayer();
            int sessions = SessionManager.getInstance().getCountSession();
            setStat("online", String.valueOf(online));
            setStat("sessions", String.valueOf(sessions));
            setStat("maps", MapManager.getInstance().maps == null ? "0" : String.valueOf(MapManager.getInstance().maps.size()));

            Runtime runtime = Runtime.getRuntime();
            long usedMb = (runtime.totalMemory() - runtime.freeMemory()) / 1024 / 1024;
            long maxMb = runtime.maxMemory() / 1024 / 1024;
            setStat("ram", usedMb + " / " + maxMb + " MB");
            setStat("cpu", String.format(Locale.US, "%.1f%%", getProcessCpuLoad() * 100));
            setStat("uptime", formatDuration(System.currentTimeMillis() - startTime));

            boolean maintenance = ServerMaintenance.getInstance().isRunning;
            String state = maintenance
                    ? "Bảo trì sau " + ServerMaintenance.getInstance().seconds + " giây"
                    : (server.isRunning ? "Đang hoạt động" : "Đang khởi động");
            setStat("maintenance", state);
            statusLabel.setText(server.isRunning ? "● SERVER ONLINE" : "● ĐANG KHỞI ĐỘNG");
            statusLabel.setForeground(server.isRunning ? SUCCESS : WARNING);

            if (GameRepository.getInstance().userData != null && GameRepository.getInstance().playerData != null) {
                long accounts = GameRepository.getInstance().userData.count();
                long characters = GameRepository.getInstance().playerData.count();
                setStat("accounts", accounts + " / " + characters);
            }
            refreshPlayerTable();
        } catch (Exception ex) {
            logger.debug("Panel đang chờ server khởi tạo: " + ex.getMessage());
        }
    }

    private void refreshItemAndOptionTables() {
        itemTableModel.setRowCount(0);
        List<ItemTemplate> templates = new ArrayList<>(ItemManager.getInstance().itemTemplates.values());
        templates.sort(Comparator.comparingInt(template -> template.id));
        for (ItemTemplate template : templates) {
            itemTableModel.addRow(new Object[]{
                    template.id,
                    template.name,
                    getItemTypeName(template.type),
                    getGenderName(template.gender),
                    template.levelRequire,
                    template.isUpToUp ? template.maxQuantity : 1
            });
        }

        optionTableModel.setRowCount(0);
        List<ItemOptionTemplate> options = new ArrayList<>(ItemManager.getInstance().itemOptionTemplates.values());
        options.sort(Comparator.comparingInt(option -> option.id));
        for (ItemOptionTemplate option : options) {
            optionTableModel.addRow(new Object[]{false, option.id, option.name, 1});
        }
    }

    private void applyItemFilter() {
        String text = itemSearchField.getText().trim().toLowerCase(Locale.ROOT);
        if (text.isEmpty()) {
            itemSorter.setRowFilter(null);
            return;
        }
        itemSorter.setRowFilter(new RowFilter<>() {
            @Override
            public boolean include(Entry<? extends DefaultTableModel, ? extends Integer> entry) {
                for (int i = 0; i < entry.getValueCount(); i++) {
                    if (String.valueOf(entry.getValue(i)).toLowerCase(Locale.ROOT).contains(text)) {
                        return true;
                    }
                }
                return false;
            }
        });
    }

    private void applyOptionFilter() {
        String text = optionSearchField.getText().trim().toLowerCase(Locale.ROOT);
        if (text.isEmpty()) {
            optionSorter.setRowFilter(null);
        } else {
            optionSorter.setRowFilter(RowFilter.regexFilter("(?i)" + java.util.regex.Pattern.quote(text), 1, 2));
        }
    }

    private void loadDefaultOptionsForSelectedItem() {
        for (int row = 0; row < optionTableModel.getRowCount(); row++) {
            optionTableModel.setValueAt(false, row, 0);
            optionTableModel.setValueAt(1, row, 3);
        }
        ItemTemplate template = getSelectedItemTemplate();
        if (template == null || ItemManager.getInstance().itemOptions == null) {
            return;
        }
        List<ItemOption> defaults = ItemManager.getInstance().itemOptions.get(template.id);
        if (defaults == null) {
            return;
        }
        for (ItemOption option : defaults) {
            int row = findOptionModelRow(option.template.id);
            if (row >= 0) {
                optionTableModel.setValueAt(true, row, 0);
                optionTableModel.setValueAt(option.param, row, 3);
            }
        }
    }

    private int findOptionModelRow(int optionId) {
        for (int row = 0; row < optionTableModel.getRowCount(); row++) {
            if (((Number) optionTableModel.getValueAt(row, 1)).intValue() == optionId) {
                return row;
            }
        }
        return -1;
    }

    private ItemTemplate getSelectedItemTemplate() {
        int viewRow = itemTable.getSelectedRow();
        if (viewRow < 0) {
            return null;
        }
        int modelRow = itemTable.convertRowIndexToModel(viewRow);
        int id = ((Number) itemTableModel.getValueAt(modelRow, 0)).intValue();
        return ItemManager.getInstance().itemTemplates.get(id);
    }

    private List<int[]> getCheckedOptions() {
        List<int[]> result = new ArrayList<>();
        if (optionTable.isEditing()) {
            optionTable.getCellEditor().stopCellEditing();
        }
        for (int row = 0; row < optionTableModel.getRowCount(); row++) {
            if (Boolean.TRUE.equals(optionTableModel.getValueAt(row, 0))) {
                int id = ((Number) optionTableModel.getValueAt(row, 1)).intValue();
                int param = Integer.parseInt(String.valueOf(optionTableModel.getValueAt(row, 3)).trim());
                result.add(new int[]{id, param});
            }
        }
        return result;
    }

    private Item buildSelectedItem() {
        ItemTemplate template = getSelectedItemTemplate();
        if (template == null) {
            throw new IllegalArgumentException("Hãy chọn một vật phẩm.");
        }
        int quantity = Integer.parseInt(itemQuantityField.getText().trim());
        int expiry = Integer.parseInt(itemExpiryField.getText().trim());
        if (quantity < 1 || quantity > 2_000_000_000 || expiry < 0) {
            throw new IllegalArgumentException("Số lượng hoặc hạn sử dụng không hợp lệ.");
        }
        if (!template.isUpToUp) {
            quantity = 1;
        } else {
            quantity = Math.min(quantity, Math.max(template.maxQuantity, 1));
        }
        Item item = ItemManager.getInstance().createItem(template.id, quantity, defaultOptionCheck.isSelected());
        item.isLock = itemLockCheck.isSelected();
        for (int[] selected : getCheckedOptions()) {
            ItemOption existing = item.getOption(selected[0]);
            if (existing == null) {
                item.options.add(new ItemOption(selected[0], selected[1]));
            } else {
                existing.param = selected[1];
            }
        }
        item.setExpiry(expiry);
        return item;
    }

    private void grantSelectedItem() {
        Player player = getSelectedPlayer();
        if (player == null) {
            showWarning("Hãy chọn người chơi ở tab Người chơi trước.");
            return;
        }
        try {
            Item item = buildSelectedItem();
            if (!player.addItem(item)) {
                showWarning("Không thể thêm vật phẩm. Túi đồ có thể đã đầy.");
                return;
            }
            player.service.setItemBag();
            player.saveData(false);
            appendActionLog("Đã buff ID " + item.template.id + " - " + item.template.name
                    + " x" + item.quantity + " cho " + player.name + ".");
            JOptionPane.showMessageDialog(this,
                    "Đã buff " + item.template.name + " cho " + player.name + ".",
                    "Thành công", JOptionPane.INFORMATION_MESSAGE);
        } catch (Exception ex) {
            showWarning(ex.getMessage() == null ? "Dữ liệu vật phẩm không hợp lệ." : ex.getMessage());
        }
    }

    private void addSelectedItemToGift() {
        try {
            Item item = buildSelectedItem();
            ItemGiftInfo info = new ItemGiftInfo();
            info.id = item.template.id;
            info.quantity = item.quantity;
            info.expiry = item.getExpiry() > 0 ? item.getExpiry() : 0;
            info.isLock = item.isLock;
            info.isDefault = defaultOptionCheck.isSelected();
            List<int[]> options = getCheckedOptions();
            info.options = options.isEmpty() ? null : options.toArray(new int[0][]);
            info.isMax = false;
            giftRewards.add(info);
            refreshGiftRewardTable();
            appendActionLog("Đã thêm " + item.template.name + " vào danh sách quà Gift Code.");
        } catch (Exception ex) {
            showWarning(ex.getMessage() == null ? "Không thể thêm quà." : ex.getMessage());
        }
    }

    private void refreshGiftRewardTable() {
        giftRewardTableModel.setRowCount(0);
        for (ItemGiftInfo reward : giftRewards) {
            ItemTemplate template = ItemManager.getInstance().itemTemplates.get(reward.id);
            int optionCount = reward.options == null ? 0 : reward.options.length;
            giftRewardTableModel.addRow(new Object[]{
                    reward.id,
                    template == null ? "Không xác định" : template.name,
                    reward.quantity,
                    reward.isLock ? "Có" : "Không",
                    reward.expiry <= 0 ? "Vĩnh viễn" : reward.expiry + " ngày",
                    optionCount + (reward.isDefault ? " + mặc định" : "")
            });
        }
    }

    private void removeSelectedGiftReward() {
        int row = giftRewardTable.getSelectedRow();
        if (row >= 0) {
            giftRewards.remove(giftRewardTable.convertRowIndexToModel(row));
            refreshGiftRewardTable();
        }
    }

    private void createGiftCode(JTextField codeField, JTextField daysField, JTextField levelField,
                                JTextField taskField, JTextField activeField, JComboBox<String> serverBox) {
        try {
            String code = codeField.getText().toLowerCase(Locale.ROOT).trim();
            if (code.length() < 5 || code.length() > 30 || !code.matches("[a-z0-9]+")) {
                throw new IllegalArgumentException("Mã phải dài 5-30 ký tự, chỉ gồm chữ thường và số.");
            }
            if (giftRewards.isEmpty()) {
                throw new IllegalArgumentException("Danh sách quà đang trống.");
            }
            if (GiftCodeManager.getInstance().codes != null && GiftCodeManager.getInstance().codes.containsKey(code)) {
                throw new IllegalArgumentException("Gift Code này đã tồn tại.");
            }
            int days = Integer.parseInt(daysField.getText().trim());
            int level = Integer.parseInt(levelField.getText().trim());
            int task = Integer.parseInt(taskField.getText().trim());
            int active = Integer.parseInt(activeField.getText().trim());
            if (days < 1 || level < 0 || task < 0 || active < 0) {
                throw new IllegalArgumentException("Điều kiện hoặc hạn dùng không hợp lệ.");
            }
            int id = GameRepository.getInstance().giftCodeData.findAll().stream()
                    .map(data -> data.id)
                    .max(Integer::compareTo)
                    .orElse(-1) + 1;
            long now = System.currentTimeMillis();
            GiftCodeData data = new GiftCodeData();
            data.id = id;
            data.code = code;
            data.items = Utils.gson.toJson(giftRewards);
            data.levelRequire = level;
            data.taskRequire = task;
            data.activePointRequire = active;
            data.createTime = new Timestamp(now);
            data.expiryTime = new Timestamp(now + days * 24L * 60L * 60L * 1000L);
            data.server = serverBox.getSelectedIndex() == 1 ? -1 : Server.ID;
            GameRepository.getInstance().giftCodeData.saveAndFlush(data);
            GiftCodeManager.getInstance().init();
            appendActionLog("Đã tạo Gift Code " + code + " gồm " + giftRewards.size() + " phần quà.");
            giftRewards.clear();
            refreshGiftRewardTable();
            refreshGiftCodeTable();
            JOptionPane.showMessageDialog(this, "Đã tạo Gift Code: " + code,
                    "Thành công", JOptionPane.INFORMATION_MESSAGE);
        } catch (NumberFormatException ex) {
            showWarning("Các điều kiện phải là số nguyên.");
        } catch (Exception ex) {
            showWarning(ex.getMessage() == null ? "Không thể tạo Gift Code." : ex.getMessage());
        }
    }

    private void refreshGiftCodeTable() {
        giftCodeTableModel.setRowCount(0);
        List<GiftCodeData> codes = GameRepository.getInstance().giftCodeData.findAll();
        codes.sort(Comparator.comparingInt((GiftCodeData data) -> data.id).reversed());
        for (GiftCodeData data : codes) {
            int rewardCount;
            try {
                ItemGiftInfo[] rewards = Utils.gson.fromJson(data.items, ItemGiftInfo[].class);
                rewardCount = rewards == null ? 0 : rewards.length;
            } catch (Exception ignored) {
                rewardCount = 0;
            }
            giftCodeTableModel.addRow(new Object[]{
                    data.id, data.code, rewardCount, data.levelRequire, data.taskRequire,
                    data.activePointRequire, data.expiryTime, data.server
            });
        }
    }

    private String getGenderName(int gender) {
        return switch (gender) {
            case 0 -> "Trái đất";
            case 1 -> "Namek";
            case 2 -> "Saiyan";
            default -> "Tất cả";
        };
    }

    private String getItemTypeName(int type) {
        return switch (type) {
            case ItemType.TYPE_GANG -> "Vũ khí / Găng";
            case ItemType.TYPE_BOI -> "Ngọc bội";
            case ItemType.TYPE_GIAY -> "Giày";
            case ItemType.TYPE_NHAN -> "Nhẫn";
            case ItemType.TYPE_QUAN -> "Quần";
            case ItemType.TYPE_DAY_CHUYEN -> "Dây chuyền";
            case ItemType.TYPE_AO -> "Áo";
            case ItemType.TYPE_RADAR -> "Radar";
            case ItemType.TYPE_AVATAR -> "Cải trang";
            case ItemType.TYPE_BONG_TAI -> "Bông tai";
            case ItemType.TYPE_THU_CUOI -> "Thú cưỡi";
            case ItemType.TYPE_MEDAL -> "Huy hiệu";
            case ItemType.TYPE_XU -> "Xu";
            case ItemType.TYPE_DIAMOND -> "Kim cương";
            case ItemType.TYPE_STONE -> "Đá nâng cấp";
            case ItemType.TYPE_BEAN -> "Đậu thần";
            case ItemType.TYPE_DRAGON_BALL -> "Ngọc rồng";
            case ItemType.TYPE_EVENT -> "Sự kiện";
            case ItemType.TYPE_BAG -> "Hành trang";
            case ItemType.TYPE_PET -> "Pet";
            case ItemType.TYPE_BODY_PET -> "Trang bị Pet";
            case ItemType.TYPE_AURA -> "Hào quang";
            default -> "Khác (" + type + ")";
        };
    }

    private void refreshPlayerTable() {
        Integer selectedId = getSelectedPlayerId();
        List<Player> players = PlayerManager.getInstance().getPlayers();
        playerTableModel.setRowCount(0);
        int rowToSelect = -1;
        for (Player player : players) {
            String location = "Chưa vào map";
            if (player.zone != null && player.zone.map != null && player.zone.map.template != null) {
                location = player.zone.map.template.name + " / " + player.zone.id;
            }
            Vector<Object> row = new Vector<>();
            row.add(player.id);
            row.add(player.name);
            row.add(player.session != null ? player.session.ip : "N/A");
            row.add(player.level);
            row.add(Utils.formatNumber(player.power));
            row.add(location);
            row.add(Utils.formatNumber(player.xu));
            row.add(Utils.formatNumber(player.diamond));
            row.add(Utils.formatNumber(player.ruby));
            playerTableModel.addRow(row);
            if (selectedId != null && selectedId == player.id) {
                rowToSelect = playerTableModel.getRowCount() - 1;
            }
        }
        if (rowToSelect >= 0) {
            int viewRow = playerTable.convertRowIndexToView(rowToSelect);
            if (viewRow >= 0) {
                playerTable.setRowSelectionInterval(viewRow, viewRow);
            }
        }
    }

    private void applyPlayerFilter() {
        String text = searchField.getText().trim();
        if (text.isEmpty()) {
            playerSorter.setRowFilter(null);
        } else {
            playerSorter.setRowFilter(RowFilter.regexFilter("(?i)" + java.util.regex.Pattern.quote(text)));
        }
    }

    private void saveServerData() {
        runBackground("Lưu dữ liệu", () -> {
            Server.getInstance().saveData();
            appendActionLog("Đã lưu dữ liệu người chơi, bang hội và ký gửi.");
        });
    }

    private void broadcastMessage() {
        JTextArea input = new JTextArea(5, 32);
        input.setLineWrap(true);
        input.setWrapStyleWord(true);
        int result = JOptionPane.showConfirmDialog(this, new JScrollPane(input),
                "Nội dung thông báo toàn server", JOptionPane.OK_CANCEL_OPTION, JOptionPane.PLAIN_MESSAGE);
        if (result == JOptionPane.OK_OPTION && !input.getText().trim().isEmpty()) {
            String message = input.getText().trim();
            Server.getInstance().service.serverChat(message);
            Server.getInstance().service.serverDialog(message);
            appendActionLog("Đã gửi thông báo: " + message);
        }
    }

    private void scheduleMaintenance() {
        if (ServerMaintenance.getInstance().isRunning) {
            showWarning("Đã có lịch bảo trì đang chạy.");
            return;
        }
        JTextField minutesField = new JTextField("5");
        JTextField messageField = new JTextField("Máy chủ cập nhật dữ liệu.");
        JPanel form = new JPanel(new GridLayout(0, 1, 4, 4));
        form.add(new JLabel("Số phút đếm ngược:"));
        form.add(minutesField);
        form.add(new JLabel("Lý do bảo trì:"));
        form.add(messageField);
        if (JOptionPane.showConfirmDialog(this, form, "Lên lịch bảo trì",
                JOptionPane.OK_CANCEL_OPTION, JOptionPane.WARNING_MESSAGE) != JOptionPane.OK_OPTION) {
            return;
        }
        try {
            int minutes = Integer.parseInt(minutesField.getText().trim());
            if (minutes < 1 || minutes > 1440) {
                throw new NumberFormatException();
            }
            int confirm = JOptionPane.showConfirmDialog(this,
                    "Server sẽ tự lưu dữ liệu và tắt sau " + minutes + " phút. Tiếp tục?",
                    "Xác nhận bảo trì", JOptionPane.YES_NO_OPTION, JOptionPane.WARNING_MESSAGE);
            if (confirm == JOptionPane.YES_OPTION) {
                ServerMaintenance.getInstance().start(messageField.getText().trim(), minutes * 60);
                appendActionLog("Đã lên lịch bảo trì sau " + minutes + " phút.");
            }
        } catch (NumberFormatException ex) {
            showWarning("Số phút phải từ 1 đến 1440.");
        }
    }

    private void kickAllPlayers() {
        List<Player> players = PlayerManager.getInstance().getPlayers();
        if (players.isEmpty()) {
            showWarning("Hiện không có người chơi online.");
            return;
        }
        int result = JOptionPane.showConfirmDialog(this,
                "Kick toàn bộ " + players.size() + " người chơi đang online?",
                "Xác nhận kick tất cả", JOptionPane.YES_NO_OPTION, JOptionPane.WARNING_MESSAGE);
        if (result == JOptionPane.YES_OPTION) {
            Server.getInstance().saveData();
            for (Player player : new ArrayList<>(players)) {
                if (player.session != null) {
                    player.session.disconnect();
                }
            }
            appendActionLog("Đã kick toàn bộ " + players.size() + " người chơi.");
        }
    }

    private void addCurrency() {
        Player player = getSelectedPlayer();
        if (player == null) {
            showWarning("Hãy chọn một người chơi trong danh sách.");
            return;
        }
        JComboBox<String> type = new JComboBox<>(new String[]{"Xu", "Kim cương", "Ruby", "Xu khóa"});
        JTextField amountField = new JTextField("1000");
        JPanel form = new JPanel(new GridLayout(0, 1, 4, 4));
        form.add(new JLabel("Nhân vật: " + player.name));
        form.add(new JLabel("Loại tài sản:"));
        form.add(type);
        form.add(new JLabel("Số lượng cộng thêm:"));
        form.add(amountField);
        if (JOptionPane.showConfirmDialog(this, form, "Cộng tài sản",
                JOptionPane.OK_CANCEL_OPTION, JOptionPane.PLAIN_MESSAGE) != JOptionPane.OK_OPTION) {
            return;
        }
        try {
            long amount = Long.parseLong(amountField.getText().trim());
            if (amount <= 0) {
                throw new NumberFormatException();
            }
            switch (type.getSelectedIndex()) {
                case 0:
                    player.xu = Math.addExact(player.xu, amount);
                    player.service.setCoin();
                    break;
                case 1:
                    player.diamond = Math.addExact(player.diamond, Math.toIntExact(amount));
                    player.service.setDiamond();
                    break;
                case 2:
                    player.ruby = Math.addExact(player.ruby, Math.toIntExact(amount));
                    player.service.setRuby();
                    break;
                case 3:
                    player.xuKhoa = Math.addExact(player.xuKhoa, amount);
                    player.service.setCoinLock();
                    break;
                default:
                    return;
            }
            player.saveData(false);
            appendActionLog("Đã cộng " + Utils.formatNumber(amount) + " " + type.getSelectedItem() + " cho " + player.name + ".");
            refreshData();
        } catch (ArithmeticException | NumberFormatException ex) {
            showWarning("Số lượng không hợp lệ hoặc vượt giới hạn dữ liệu.");
        }
    }

    private void lockSelectedPlayer() {
        Player player = getSelectedPlayer();
        if (player == null) {
            showWarning("Hãy chọn một người chơi trong danh sách.");
            return;
        }
        JTextField hoursField = new JTextField("24");
        JTextField reasonField = new JTextField("Vi phạm quy định máy chủ");
        JPanel form = new JPanel(new GridLayout(0, 1, 4, 4));
        form.add(new JLabel("Nhân vật: " + player.name));
        form.add(new JLabel("Số giờ khóa đăng nhập:"));
        form.add(hoursField);
        form.add(new JLabel("Lý do:"));
        form.add(reasonField);
        if (JOptionPane.showConfirmDialog(this, form, "Khóa người chơi",
                JOptionPane.OK_CANCEL_OPTION, JOptionPane.WARNING_MESSAGE) != JOptionPane.OK_OPTION) {
            return;
        }
        try {
            int hours = Integer.parseInt(hoursField.getText().trim());
            if (hours < 1 || hours > 87600) {
                throw new NumberFormatException();
            }
            int affected = Server.getInstance().service.lockPlayer(
                    player.name, hours, reasonField.getText().trim(), false, 0);
            appendActionLog("Đã khóa " + player.name + " trong " + hours + " giờ. Bản ghi: " + affected);
        } catch (NumberFormatException ex) {
            showWarning("Số giờ khóa không hợp lệ.");
        }
    }

    private void kickSelectedPlayer() {
        Player player = getSelectedPlayer();
        if (player == null) {
            showWarning("Hãy chọn một người chơi trong danh sách.");
            return;
        }
        int result = JOptionPane.showConfirmDialog(this, "Kick người chơi " + player.name + "?",
                "Xác nhận kick", JOptionPane.YES_NO_OPTION, JOptionPane.WARNING_MESSAGE);
        if (result == JOptionPane.YES_OPTION && player.session != null) {
            player.saveData(false);
            player.session.disconnect();
            appendActionLog("Đã kick người chơi " + player.name + ".");
        }
    }

    private void showSelectedPlayerInfo() {
        Player player = getSelectedPlayer();
        if (player == null) {
            showWarning("Hãy chọn một người chơi trong danh sách.");
            return;
        }
        String map = player.zone == null ? "Chưa vào map"
                : player.zone.map.template.name + " - khu " + player.zone.id;
        String info = "ID: " + player.id
                + "\nTên: " + player.name
                + "\nTài khoản ID: " + player.userId
                + "\nIP: " + (player.session == null ? "N/A" : player.session.ip)
                + "\nCấp: " + player.level
                + "\nSức mạnh: " + Utils.formatNumber(player.power)
                + "\nTiềm năng: " + Utils.formatNumber(player.potential)
                + "\nVị trí: " + map
                + "\nXu: " + Utils.formatNumber(player.xu)
                + "\nXu khóa: " + Utils.formatNumber(player.xuKhoa)
                + "\nKim cương: " + Utils.formatNumber(player.diamond)
                + "\nRuby: " + Utils.formatNumber(player.ruby);
        JTextArea area = new JTextArea(info);
        area.setEditable(false);
        area.setFont(new Font("Segoe UI", Font.PLAIN, 14));
        area.setBorder(new EmptyBorder(10, 10, 10, 10));
        JOptionPane.showMessageDialog(this, area, "Thông tin người chơi", JOptionPane.INFORMATION_MESSAGE);
    }

    private Player getSelectedPlayer() {
        Integer id = getSelectedPlayerId();
        return id == null ? null : PlayerManager.getInstance().findPlayerById(id);
    }

    private Integer getSelectedPlayerId() {
        int viewRow = playerTable.getSelectedRow();
        if (viewRow < 0) {
            return null;
        }
        int modelRow = playerTable.convertRowIndexToModel(viewRow);
        Object value = playerTableModel.getValueAt(modelRow, 0);
        return value instanceof Integer ? (Integer) value : Integer.valueOf(value.toString());
    }

    private void confirmShutdown() {
        int result = JOptionPane.showConfirmDialog(this,
                "Lưu dữ liệu và tắt máy chủ ngay bây giờ?",
                "Tắt server", JOptionPane.YES_NO_OPTION, JOptionPane.WARNING_MESSAGE);
        if (result == JOptionPane.YES_OPTION) {
            if (refreshTimer != null) {
                refreshTimer.stop();
            }
            try {
                Server.getInstance().saveData();
                Server.getInstance().stop();
            } finally {
                System.exit(0);
            }
        }
    }

    private void runBackground(String action, Runnable task) {
        statusLabel.setText("● " + action.toUpperCase(Locale.ROOT) + "...");
        statusLabel.setForeground(WARNING);
        CompletableFuture.runAsync(task).whenComplete((unused, throwable) -> SwingUtilities.invokeLater(() -> {
            if (throwable == null) {
                statusLabel.setText("● SERVER ONLINE");
                statusLabel.setForeground(SUCCESS);
            } else {
                statusLabel.setText("● THAO TÁC THẤT BẠI");
                statusLabel.setForeground(DANGER);
                JOptionPane.showMessageDialog(this, throwable.getMessage(), "Lỗi", JOptionPane.ERROR_MESSAGE);
            }
        }));
    }

    private void redirectLogs() {
        OutputStream output = new OutputStream() {
            @Override
            public void write(int b) throws IOException {
                appendLog(String.valueOf((char) b));
            }

            @Override
            public void write(byte[] bytes, int offset, int length) {
                appendLog(new String(bytes, offset, length));
            }
        };
        System.setOut(new PrintStream(output, true));
        System.setErr(new PrintStream(output, true));

        Logger root = Logger.getRootLogger();
        java.util.Enumeration<?> appenders = root.getAllAppenders();
        while (appenders.hasMoreElements()) {
            Object appender = appenders.nextElement();
            if (appender instanceof ConsoleAppender) {
                root.removeAppender((org.apache.log4j.Appender) appender);
            }
        }
        root.addAppender(new AppenderSkeleton() {
            @Override
            protected void append(LoggingEvent event) {
                String message = event.getRenderedMessage();
                appendLog(String.format("[%s] %s%n", event.getLevel(), message));
                if (event.getThrowableStrRep() != null) {
                    appendLog(String.join(System.lineSeparator(), event.getThrowableStrRep()) + System.lineSeparator());
                }
            }

            public void close() {}
            public boolean requiresLayout() { return false; }
        });
    }

    private void appendActionLog(String message) {
        appendLog("[PANEL] " + message + System.lineSeparator());
    }

    private void appendLog(String text) {
        SwingUtilities.invokeLater(() -> {
            logArea.append(text);
            int maxChars = 250_000;
            if (logArea.getDocument().getLength() > maxChars) {
                logArea.replaceRange("", 0, 50_000);
            }
        });
    }

    private double getProcessCpuLoad() {
        java.lang.management.OperatingSystemMXBean bean = ManagementFactory.getOperatingSystemMXBean();
        if (bean instanceof com.sun.management.OperatingSystemMXBean) {
            double load = ((com.sun.management.OperatingSystemMXBean) bean).getProcessCpuLoad();
            return load < 0 ? 0 : load;
        }
        return 0;
    }

    private String formatDuration(long millis) {
        long totalSeconds = millis / 1000;
        long days = totalSeconds / 86400;
        long hours = totalSeconds % 86400 / 3600;
        long minutes = totalSeconds % 3600 / 60;
        long seconds = totalSeconds % 60;
        return days > 0
                ? String.format("%dd %02d:%02d:%02d", days, hours, minutes, seconds)
                : String.format("%02d:%02d:%02d", hours, minutes, seconds);
    }

    private void setStat(String key, String value) {
        JLabel label = statValues.get(key);
        if (label != null) {
            label.setText(value);
        }
    }

    private JPanel panel() {
        return panel(new FlowLayout(FlowLayout.LEFT, 0, 0));
    }

    private JPanel panel(LayoutManager layout) {
        JPanel panel = new JPanel(layout);
        panel.setOpaque(true);
        panel.setBackground(BACKGROUND);
        return panel;
    }

    private JLabel label(String text, int size, int style, Color color) {
        JLabel label = new JLabel(text);
        label.setFont(new Font("Segoe UI", style, size));
        label.setForeground(color);
        return label;
    }

    private JLabel sectionLabel(String text) {
        JLabel label = label(text, 11, Font.BOLD, MUTED);
        label.setBorder(new EmptyBorder(0, 4, 8, 0));
        label.setAlignmentX(Component.LEFT_ALIGNMENT);
        return label;
    }

    private JButton sidebarButton(String text, Color color, java.awt.event.ActionListener listener) {
        JButton button = new JButton(text);
        button.setMaximumSize(new Dimension(Integer.MAX_VALUE, 38));
        button.setPreferredSize(new Dimension(200, 38));
        button.setAlignmentX(Component.LEFT_ALIGNMENT);
        button.setFocusPainted(false);
        button.setBorderPainted(false);
        button.setOpaque(true);
        button.setBackground(color);
        button.setForeground(Color.WHITE);
        button.setFont(new Font("Segoe UI", Font.BOLD, 12));
        button.setCursor(Cursor.getPredefinedCursor(Cursor.HAND_CURSOR));
        button.addActionListener(listener);
        button.setBorder(new EmptyBorder(9, 12, 9, 12));
        JPanel spacer = new JPanel();
        spacer.setMaximumSize(new Dimension(1, 7));
        spacer.setOpaque(false);
        return button;
    }

    private JButton compactButton(String text, Color color) {
        JButton button = new JButton(text);
        button.setFocusPainted(false);
        button.setBorderPainted(false);
        button.setBackground(color);
        button.setForeground(TEXT);
        button.setFont(new Font("Segoe UI", Font.BOLD, 11));
        return button;
    }

    private void styleTextField(JTextField field) {
        field.setBackground(SURFACE);
        field.setForeground(TEXT);
        field.setCaretColor(TEXT);
        field.setFont(new Font("Segoe UI", Font.PLAIN, 13));
        field.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(BORDER),
                new EmptyBorder(6, 10, 6, 10)));
    }

    private void styleAdminTable(JTable table) {
        table.setRowHeight(28);
        table.setFont(new Font("Segoe UI", Font.PLAIN, 12));
        table.setForeground(TEXT);
        table.setBackground(SURFACE);
        table.setSelectionBackground(new Color(37, 99, 235));
        table.setSelectionForeground(Color.WHITE);
        table.setGridColor(BORDER);
        table.setShowVerticalLines(false);
        table.getTableHeader().setBackground(SURFACE_ALT);
        table.getTableHeader().setForeground(TEXT);
        table.getTableHeader().setFont(new Font("Segoe UI", Font.BOLD, 12));
    }

    private void styleCheckBox(JCheckBox checkBox) {
        checkBox.setOpaque(false);
        checkBox.setForeground(TEXT);
        checkBox.setFont(new Font("Segoe UI", Font.BOLD, 12));
        checkBox.setFocusPainted(false);
    }

    private void addFilterListener(JTextField field, Runnable filter) {
        field.getDocument().addDocumentListener(new DocumentListener() {
            public void insertUpdate(DocumentEvent e) { filter.run(); }
            public void removeUpdate(DocumentEvent e) { filter.run(); }
            public void changedUpdate(DocumentEvent e) { filter.run(); }
        });
    }

    private void addLabeledField(JPanel panel, String caption, JTextField field, int width) {
        panel.add(label(caption, 12, Font.BOLD, TEXT));
        field.setPreferredSize(new Dimension(width, 30));
        styleTextField(field);
        panel.add(field);
    }

    private void showWarning(String message) {
        JOptionPane.showMessageDialog(this, message, "Thông báo", JOptionPane.WARNING_MESSAGE);
    }
}
