package com.beemobi.rongthanonline.bot.testing;

import com.beemobi.rongthanonline.server.ServerGUI;

import javax.swing.JButton;
import javax.swing.JLabel;
import javax.swing.JPanel;
import javax.swing.JScrollPane;
import javax.swing.JTabbedPane;
import javax.swing.JTable;
import javax.swing.ListSelectionModel;
import javax.swing.Timer;
import javax.swing.table.AbstractTableModel;
import java.awt.BorderLayout;
import java.awt.Component;
import java.awt.Container;
import java.awt.FlowLayout;
import java.awt.Window;
import java.util.List;

public final class BotAdminPanel extends JPanel {
    private static final String KEY = "nro.bot.manager.attached";
    private static final String[] PLANETS = {"Trái Đất", "Namek", "Saiyan"};
    private final BotManager manager;
    private final Model model = new Model();
    private final JTable table = new JTable(model);
    private final JLabel status = new JLabel();
    private final JButton enable = new JButton("Bật bot đã chọn");
    private final JButton disable = new JButton("Tắt bot đã chọn");
    private final Timer refreshTimer = new Timer(1_500, event -> refresh());
    private String notice = "";

    private BotAdminPanel(BotManager manager) {
        super(new BorderLayout(8, 8));
        this.manager = manager;
        table.setAutoCreateRowSorter(true);
        table.setSelectionMode(ListSelectionModel.SINGLE_SELECTION);
        table.setFillsViewportHeight(true);
        table.getSelectionModel().addListSelectionListener(event -> refreshButtons());
        enable.addActionListener(event -> toggle(true));
        disable.addActionListener(event -> toggle(false));
        JPanel actions = new JPanel(new FlowLayout(FlowLayout.LEADING));
        actions.add(enable);
        actions.add(disable);
        actions.add(status);
        add(actions, BorderLayout.NORTH);
        add(new JScrollPane(table), BorderLayout.CENTER);
    }

    static void install(BotManager manager) {
        for (Window window : Window.getWindows()) {
            if (window instanceof ServerGUI frame && frame.isDisplayable()
                    && frame.getRootPane().getClientProperty(KEY) == null) {
                JTabbedPane tabs = findTabs(frame.getContentPane());
                if (tabs != null) {
                    tabs.addTab("Bot kiểm thử", new BotAdminPanel(manager));
                    frame.getRootPane().putClientProperty(KEY, true);
                }
            }
        }
    }

    private static JTabbedPane findTabs(Container root) {
        for (Component child : root.getComponents()) {
            if (child instanceof JTabbedPane tabs) {
                return tabs;
            }
            if (child instanceof Container container) {
                JTabbedPane nested = findTabs(container);
                if (nested != null) {
                    return nested;
                }
            }
        }
        return null;
    }

    @Override
    public void addNotify() {
        super.addNotify();
        refresh();
        refreshTimer.start();
    }

    @Override
    public void removeNotify() {
        refreshTimer.stop();
        super.removeNotify();
    }

    private void refresh() {
        BotManager.Row oldSelection = selected();
        List<BotManager.Row> latest = manager.rows();
        if (!model.rows.equals(latest)) {
            model.rows = latest;
            model.fireTableDataChanged();
            if (oldSelection != null) {
                for (int i = 0; i < latest.size(); i++) {
                    if (latest.get(i).config().id() == oldSelection.config().id()) {
                        int view = table.convertRowIndexToView(i);
                        table.setRowSelectionInterval(view, view);
                        break;
                    }
                }
            }
        }
        status.setText(manager.message() + (notice.isBlank() ? "" : " · " + notice));
        refreshButtons();
    }

    private BotManager.Row selected() {
        int view = table.getSelectedRow();
        return view < 0 ? null : model.rows.get(table.convertRowIndexToModel(view));
    }

    private void toggle(boolean enabled) {
        BotManager.Row row = selected();
        if (row != null) {
            notice = "Đang lưu...";
            manager.setEnabled(row.config().id(), enabled, result -> {
                notice = result;
                refresh();
            });
            refresh();
        }
    }

    private void refreshButtons() {
        BotManager.Row row = selected();
        enable.setEnabled(row != null && !row.config().enabled());
        disable.setEnabled(row != null && row.config().enabled());
    }

    private static final class Model extends AbstractTableModel {
        private final String[] headers = {"ID", "Tên", "Hành tinh", "Bật", "Cấp", "Map/khu",
                "HP", "Nhiệm vụ", "Đệ tử", "Pet", "Chế tạo", "Hoạt động"};
        private List<BotManager.Row> rows = List.of();

        @Override public int getRowCount() { return rows.size(); }
        @Override public int getColumnCount() { return headers.length; }
        @Override public String getColumnName(int column) { return headers[column]; }

        @Override
        public Object getValueAt(int row, int column) {
            BotManager.Row bot = rows.get(row);
            BotManager.Config c = bot.config();
            BotManager.RuntimeState r = bot.runtime();
            return switch (column) {
                case 0 -> c.id();
                case 1 -> c.name();
                case 2 -> c.planet() >= 0 && c.planet() < PLANETS.length ? PLANETS[c.planet()] : "?";
                case 3 -> c.enabled() ? "Bật" : "Tắt";
                case 4 -> r == null ? c.startLevel() : r.level();
                case 5 -> r == null || r.map() == null ? "—" : r.map() + "/" + r.zone();
                case 6 -> r == null || r.maxHp() == 0 ? "—" : r.hp() + "/" + r.maxHp();
                case 7 -> r == null ? "—" : r.task();
                case 8 -> r != null && r.disciple() ? "Có" : "—";
                case 9 -> r != null && r.pet() ? "Có" : "—";
                case 10 -> r != null && r.crafted() ? "Đã thử" : "—";
                default -> r == null ? "Đã tắt" : r.state();
            };
        }
    }
}
