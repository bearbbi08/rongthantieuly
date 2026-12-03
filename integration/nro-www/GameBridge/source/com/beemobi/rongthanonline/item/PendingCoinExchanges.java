package com.beemobi.rongthanonline.item;

import com.beemobi.rongthanonline.achievement.AchievementManager;
import com.beemobi.rongthanonline.data.PlayerData;
import com.beemobi.rongthanonline.mission.MissionManager;
import com.beemobi.rongthanonline.mission.MissionType;
import com.google.gson.Gson;
import com.google.gson.JsonObject;
import org.apache.log4j.Logger;

import javax.sql.DataSource;
import java.sql.Connection;
import java.sql.PreparedStatement;
import java.sql.SQLException;
import java.sql.Statement;
import java.sql.Timestamp;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.HashMap;
import java.util.List;

public final class PendingCoinExchanges {
    private static final Logger logger = Logger.getLogger(PendingCoinExchanges.class);
    private static final Gson gson = new Gson();
    private static final int HSO_COIN_ORDER_TYPE = 5;
    private static final int RECHARGE_ACHIEVEMENT_ID = 9;
    private static volatile DataSource dataSource;
    private static final String PENDING = """
            FROM nro_web_coin_exchange x JOIN rto_hso_account h
                ON h.hso_account_id=x.hso_account_id AND h.rto_user_id=x.rto_user_id
            WHERE x.server_id=? AND x.player_id=? AND x.rto_user_id=? AND x.delivered_at IS NULL
            """;

    private record Exchange(long id, int diamonds, Timestamp createdAt) { }

    private record PlayerCredit(int diamond, String recharge, String achievement, String missionRecharge) {
        void applyTo(PlayerData player) {
            player.diamond = diamond;
            player.recharge = recharge;
            player.achievement = achievement;
            player.missionRecharge = missionRecharge;
        }
    }

    private PendingCoinExchanges() { }

    public static void initialize(DataSource source) {
        dataSource = null;
        try (var connection = source.getConnection(); var query = connection.createStatement()) {
            try (var tables = query.executeQuery("""
                    SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'
                      AND TABLE_NAME IN ('rto_player','rto_order','nro_web_coin_exchange')
                    """)) {
                if (!tables.next() || tables.getInt(1) != 3) {
                    throw new SQLException("Recharge requires InnoDB player, order and exchange tables.");
                }
            }
            try (var result = query.executeQuery("""
                     SELECT x.id,x.diamonds,x.delivered_at,p.recharge,p.achievement,p.mission_recharge,
                            o.order_id,o.order_code,o.status,o.type
                     FROM nro_web_coin_exchange x
                     JOIN rto_player p ON p.id=x.player_id
                     JOIN rto_order o ON o.user_id=p.user_id
                     WHERE 1=0
                     """)) {
                dataSource = source;
                logger.info("HSO Coin exchange ready. NRO diamond recharge tracking enabled.");
            }
        } catch (SQLException exception) {
            logger.warn("HSO Coin exchange unavailable. Check 01-NRO-WWW.sql and Java permissions for "
                    + "rto_player, rto_order and nro_web_coin_exchange.", exception);
        }
    }

    // The login path holds the session lock and reads the committed balance before the player joins.
    public static void deliver(PlayerData player) throws SQLException {
        DataSource source = dataSource;
        if (source == null) {
            return;
        }
        try (Connection connection = source.getConnection()) {
            try (var query = connection.prepareStatement("SELECT x.id " + PENDING + " LIMIT 1")) {
                bindPlayer(query, player);
                try (var result = query.executeQuery()) {
                    if (!result.next()) {
                        return;
                    }
                }
            }
            connection.setAutoCommit(false);
            try {
                PlayerCredit credit = credit(connection, player);
                connection.commit();
                credit.applyTo(player);
            } catch (SQLException | RuntimeException failure) {
                try {
                    connection.rollback();
                } catch (SQLException rollback) {
                    failure.addSuppressed(rollback);
                }
                throw new SQLException("HSO Coin exchange delivery failed for character " + player.id, failure);
            }
        }
    }

    private static PlayerCredit credit(Connection connection, PlayerData player) throws SQLException {
        PlayerCredit before;
        try (var query = connection.prepareStatement(
                """
                SELECT diamond,recharge,achievement,mission_recharge FROM rto_player
                WHERE server=? AND id=? AND user_id=? FOR UPDATE
                """)) {
            bindPlayer(query, player);
            try (var result = query.executeQuery()) {
                if (!result.next()) {
                    throw new SQLException("Character changed before Coin exchange delivery.");
                }
                before = new PlayerCredit(result.getInt("diamond"), result.getString("recharge"),
                        result.getString("achievement"), result.getString("mission_recharge"));
            }
        }

        int startBalance = Math.max(0, before.diamond());
        long available = Integer.MAX_VALUE - (long)startBalance - legacyPending(connection, player);
        int delivered = 0;
        List<Exchange> confirmed = new ArrayList<>();
        try (var query = connection.prepareStatement(
                "SELECT x.id,x.diamonds,x.created_at " + PENDING + " ORDER BY x.id FOR UPDATE")) {
            bindPlayer(query, player);
            try (var result = query.executeQuery()) {
                while (result.next()) {
                    long diamonds = result.getLong(2);
                    if (diamonds > 0 && diamonds <= available - delivered) {
                        int quantity = (int) diamonds;
                        delivered += quantity;
                        confirmed.add(new Exchange(result.getLong(1), quantity, result.getTimestamp(3)));
                    }
                }
            }
        }
        if (confirmed.isEmpty()) {
            return before;
        }

        JsonObject recharge = gson.fromJson(before.recharge(), JsonObject.class);
        if (recharge == null) {
            recharge = new JsonObject();
        }
        int rechargeTotal = recharge.has("diamond") ? recharge.get("diamond").getAsInt() : 0;
        recharge.addProperty("diamond", addRechargePoints(rechargeTotal, delivered));
        PlayerCredit after = new PlayerCredit(startBalance + delivered, gson.toJson(recharge),
                updateAchievement(before.achievement(), delivered),
                updateRechargeMissions(before.missionRecharge(), delivered));

        try (var update = connection.prepareStatement(
                """
                UPDATE rto_player SET diamond=?,recharge=?,achievement=?,mission_recharge=?
                WHERE server=? AND id=? AND user_id=?
                """)) {
            update.setInt(1, after.diamond());
            update.setString(2, after.recharge());
            update.setString(3, after.achievement());
            update.setString(4, after.missionRecharge());
            update.setInt(5, player.server);
            update.setInt(6, player.id);
            update.setInt(7, player.userId);
            if (update.executeUpdate() != 1) {
                throw new SQLException("Character diamond balance was not saved.");
            }
        }
        recordRechargeOrders(connection, player, confirmed);
        return after;
    }

    private static void recordRechargeOrders(Connection connection, PlayerData player, List<Exchange> exchanges)
            throws SQLException {
        // Persist the game receipt and web confirmation in the same transaction as the player state.
        try (var order = connection.prepareStatement("""
                INSERT INTO rto_order
                    (server,user_id,type,diamond,coin,status,order_id,order_code,create_time,update_time)
                VALUES (?,?,?,?,0,1,?,?,?,CURRENT_TIMESTAMP)
                """);
             var confirm = connection.prepareStatement(
                     "UPDATE nro_web_coin_exchange SET delivered_at=CURRENT_TIMESTAMP WHERE id=? AND delivered_at IS NULL")) {
            for (Exchange exchange : exchanges) {
                order.setInt(1, player.server);
                order.setInt(2, player.userId);
                order.setInt(3, HSO_COIN_ORDER_TYPE);
                order.setInt(4, exchange.diamonds());
                order.setLong(5, exchange.id());
                order.setString(6, "HSO-COIN-" + exchange.id());
                order.setTimestamp(7, exchange.createdAt());
                order.addBatch();

                confirm.setLong(1, exchange.id());
                confirm.addBatch();
            }
            requireEachWrite(order.executeBatch(), exchanges.size());
            requireEachWrite(confirm.executeBatch(), exchanges.size());
        }
    }

    private static void requireEachWrite(int[] counts, int size) throws SQLException {
        if (counts.length != size) {
            throw new SQLException("Incomplete HSO Coin recharge batch.");
        }
        for (int count : counts) {
            if (count != 1 && count != Statement.SUCCESS_NO_INFO) {
                throw new SQLException("HSO Coin recharge receipt was not saved.");
            }
        }
    }

    private static String updateAchievement(String json, int diamonds) {
        if (!AchievementManager.getInstance().achievements.containsKey(RECHARGE_ACHIEVEMENT_ID)) {
            return json;
        }
        List<int[]> rows = new ArrayList<>(Arrays.asList(progressRows(json)));
        for (int[] row : rows) {
            if (row[0] == RECHARGE_ACHIEVEMENT_ID) {
                row[1] = addRechargePoints(row[1], diamonds);
                return gson.toJson(rows);
            }
        }
        rows.add(new int[]{RECHARGE_ACHIEVEMENT_ID, diamonds, 0});
        return gson.toJson(rows);
    }

    private static String updateRechargeMissions(String json, int diamonds) {
        var previous = new HashMap<Integer, int[]>();
        for (int[] row : progressRows(json)) {
            previous.put(row[0], row);
        }
        List<int[]> missions = new ArrayList<>();
        for (var template : MissionManager.getInstance().missionRechargeTemplates.values()) {
            int[] row = previous.getOrDefault(template.id, new int[]{template.id, MissionType.CHUA_HOAN_THANH, 0});
            int points = addRechargePoints(row[2], diamonds);
            int status = row[1] == MissionType.CHUA_HOAN_THANH && points >= template.param
                    ? MissionType.CHUA_NHAN_THUONG : row[1];
            missions.add(new int[]{template.id, status, points});
        }
        return gson.toJson(missions);
    }

    private static int[][] progressRows(String json) {
        int[][] rows = gson.fromJson(json, int[][].class);
        return rows == null ? new int[0][] : rows;
    }

    private static int addRechargePoints(int existing, int diamonds) {
        return (int) Math.min(Integer.MAX_VALUE, (long) Math.max(0, existing) + diamonds);
    }

    private static long legacyPending(Connection connection, PlayerData player) throws SQLException {
        try (var query = connection.prepareStatement("""
                SELECT COALESCE(SUM(diamond),0) FROM rto_order
                WHERE server=? AND user_id=? AND status=0 AND type<>4 AND diamond>0
                """)) {
            query.setInt(1, player.server);
            query.setInt(2, player.userId);
            try (var result = query.executeQuery()) {
                result.next();
                return result.getLong(1);
            }
        }
    }

    private static void bindPlayer(PreparedStatement query, PlayerData player) throws SQLException {
        query.setInt(1, player.server);
        query.setInt(2, player.id);
        query.setInt(3, player.userId);
    }
}
