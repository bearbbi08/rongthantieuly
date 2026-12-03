package com.beemobi.rongthanonline.bot.testing;

import com.beemobi.rongthanonline.map.MapManager;
import com.beemobi.rongthanonline.server.Server;
import com.beemobi.rongthanonline.server.ServerMaintenance;
import org.apache.log4j.Logger;
import org.springframework.beans.factory.DisposableBean;
import org.springframework.context.event.ContextRefreshedEvent;
import org.springframework.context.event.EventListener;
import org.springframework.stereotype.Component;

import javax.sql.DataSource;
import javax.swing.SwingUtilities;
import java.awt.GraphicsEnvironment;
import java.sql.Connection;
import java.sql.PreparedStatement;
import java.sql.ResultSet;
import java.sql.SQLException;
import java.sql.Types;
import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.Objects;
import java.util.concurrent.Executors;
import java.util.concurrent.ScheduledExecutorService;
import java.util.concurrent.TimeUnit;
import java.util.concurrent.atomic.AtomicBoolean;
import java.util.function.Consumer;

@Component
public final class BotManager implements DisposableBean {
    private static final Logger LOG = Logger.getLogger(BotManager.class);
    private static final String SELECT = """
            SELECT id, name, planet, head, body, enabled, chat_enabled, start_level, start_task, map_id
            FROM data_bot WHERE server_id = ? ORDER BY id
            """;
    private static final String UPDATE = """
            UPDATE data_bot SET runtime_level = ?, runtime_map = ?, runtime_zone = ?, runtime_task = ?,
                 runtime_state = ?, runtime_hp = ?, runtime_max_hp = ?, runtime_disciple = ?,
                 runtime_pet = ?, runtime_crafted = ?, last_seen = CURRENT_TIMESTAMP
            WHERE id = ? AND server_id = ? AND enabled = 1
            """;

    public record Config(int id, String name, int planet, int head, int body,
                         boolean enabled, boolean chatEnabled, int startLevel, int startTask, int mapId) {}

    public record RuntimeState(int level, Integer map, Integer zone, String task, String state,
                               long hp, long maxHp, boolean disciple, boolean pet, boolean crafted) {}

    public record Row(Config config, RuntimeState runtime) {}

    private final DataSource source;
    private final ScheduledExecutorService worker = Executors.newSingleThreadScheduledExecutor(task -> {
        Thread thread = new Thread(task, "nro-bot-manager");
        thread.setDaemon(true);
        return thread;
    });
    private final AtomicBoolean started = new AtomicBoolean();
    private final Map<Integer, TrainingBot> active = new LinkedHashMap<>();
    private volatile List<Row> rows = List.of();
    private volatile String message = "Chờ máy chủ nạp dữ liệu";
    private String lastFailure;

    public BotManager(DataSource source) {
        this.source = source;
    }

    // The game blocks in its command-line runner while listening for players.
    // This event occurs before that runner. The worker waits for the game itself.
    @EventListener(ContextRefreshedEvent.class)
    public void start() {
        if (started.compareAndSet(false, true)) {
            worker.scheduleWithFixedDelay(this::refresh, 1, 4, TimeUnit.SECONDS);
            LOG.info("BotManager đã khởi tạo");
        }
    }

    public List<Row> rows() {
        return rows;
    }

    public String message() {
        return message;
    }

    public void setEnabled(int id, boolean enabled, Consumer<String> callback) {
        if (worker.isShutdown()) {
            SwingUtilities.invokeLater(() -> callback.accept("BotManager đã dừng."));
            return;
        }
        worker.execute(() -> {
            String result;
            try (Connection connection = source.getConnection();
                 PreparedStatement command = connection.prepareStatement("UPDATE data_bot SET enabled=? WHERE id=? AND server_id=?")) {
                command.setQueryTimeout(4);
                command.setBoolean(1, enabled);
                command.setInt(2, id);
                command.setInt(3, Server.ID);
                result = command.executeUpdate() == 0 ? "Không tìm thấy bot." : (enabled ? "Đã bật bot." : "Đã tắt bot.");
            } catch (SQLException failure) {
                LOG.warn("Không lưu được công tắc bot #" + id + " SQLState=" + failure.getSQLState());
                result = "Không lưu được. Kiểm tra bảng data_bot và quyền ghi.";
            }
            refresh();
            String confirmation = result;
            SwingUtilities.invokeLater(() -> callback.accept(confirmation));
        });
    }

    private void refresh() {
        if (!GraphicsEnvironment.isHeadless()) {
            SwingUtilities.invokeLater(() -> BotAdminPanel.install(this));
        }
        Server game = Server.getInstance();
        if (!game.isRunning || game.isMaintained || ServerMaintenance.getInstance().isRunning
                || MapManager.getInstance().maps == null) {
            stopAll();
            message = "Chờ SPARKS chạy";
            return;
        }
        try (Connection connection = source.getConnection()) {
            Map<Integer, Config> configs = new LinkedHashMap<>();
            try (PreparedStatement query = connection.prepareStatement(SELECT)) {
                query.setQueryTimeout(4);
                query.setInt(1, Server.ID);
                try (ResultSet result = query.executeQuery()) {
                    while (result.next()) {
                        Config config = new Config(result.getInt("id"), result.getString("name"),
                                result.getInt("planet"), result.getInt("head"), result.getInt("body"),
                                result.getBoolean("enabled"), result.getBoolean("chat_enabled"),
                                result.getInt("start_level"), result.getInt("start_task"), result.getInt("map_id"));
                        configs.put(config.id(), config);
                    }
                }
            }
            active.entrySet().removeIf(entry -> {
                Config config = configs.get(entry.getKey());
                if (config != null && config.enabled() && config.equals(entry.getValue().config)) {
                    return false;
                }
                entry.getValue().stopBot();
                return true;
            });
            List<Row> nextRows = new ArrayList<>(configs.size());
            try (PreparedStatement save = connection.prepareStatement(UPDATE)) {
                save.setQueryTimeout(4);
                for (Config config : configs.values()) {
                    RuntimeState state = null;
                    if (config.enabled()) {
                        state = runtime(config);
                        setState(save, config.id(), state);
                        save.addBatch();
                    }
                    nextRows.add(new Row(config, state));
                }
                save.executeBatch();
            }
            rows = List.copyOf(nextRows);
            message = active.size() + " bot đang chạy / " + configs.size() + " cấu hình";
            lastFailure = null;
        } catch (SQLException failure) {
            stopAll();
            reportProblem("42S02".equals(failure.getSQLState()) ? "Chưa có bảng data_bot. Nhập tệp SQL rồi thử lại."
                    : "Không đọc/ghi được data_bot. Kiểm tra kết nối, cột và quyền SQL.");
        } catch (RuntimeException failure) {
            stopAll();
            reportProblem("BotManager gặp lỗi: " + failure.getClass().getSimpleName());
        }
    }

    private RuntimeState runtime(Config config) {
        try {
            TrainingBot bot = active.get(config.id());
            if (bot == null) {
                bot = new TrainingBot(config);
                if (!bot.spawn()) {
                    return waiting(config, "Chờ map/khu phù hợp");
                }
                active.put(config.id(), bot);
                LOG.info("Bot #" + config.id() + " vào map " + bot.mapId);
            }
            return bot.runtime();
        } catch (RuntimeException failure) {
            return waiting(config, failure instanceof IllegalArgumentException ? failure.getMessage()
                    : "Lỗi tạo bot: " + failure.getClass().getSimpleName());
        }
    }

    private RuntimeState waiting(Config config, String reason) {
        return new RuntimeState(config.startLevel(), null, null, "#" + config.startTask(), reason,
                0, 0, false, false, false);
    }

    private void setState(PreparedStatement save, int id, RuntimeState state) throws SQLException {
        save.setInt(1, state.level());
        save.setObject(2, state.map(), Types.INTEGER);
        save.setObject(3, state.zone(), Types.INTEGER);
        save.setString(4, shortText(state.task(), 160));
        save.setString(5, shortText(state.state(), 160));
        save.setLong(6, state.hp());
        save.setLong(7, state.maxHp());
        save.setBoolean(8, state.disciple());
        save.setBoolean(9, state.pet());
        save.setBoolean(10, state.crafted());
        save.setInt(11, id);
        save.setInt(12, Server.ID);
    }

    private static String shortText(String value, int max) {
        return value == null || value.length() <= max ? value : value.substring(0, max);
    }

    private void reportProblem(String detail) {
        if (!Objects.equals(detail, lastFailure)) {
            lastFailure = detail;
            LOG.warn(detail);
        }
        rows = List.of();
        message = detail;
    }

    private void stopAll() {
        for (TrainingBot bot : active.values()) {
            bot.stopBot();
        }
        active.clear();
    }

    @Override
    public void destroy() {
        if (!worker.isShutdown()) {
            worker.submit(this::stopAll);
            worker.shutdown();
        }
    }
}
