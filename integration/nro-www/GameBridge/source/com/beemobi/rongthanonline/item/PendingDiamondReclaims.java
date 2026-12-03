package com.beemobi.rongthanonline.item;

import com.beemobi.rongthanonline.data.PlayerData;
import org.apache.log4j.Logger;

import javax.sql.DataSource;
import java.sql.Connection;
import java.sql.PreparedStatement;
import java.sql.SQLException;
import java.util.ArrayList;
import java.util.List;

public final class PendingDiamondReclaims {
    private static final Logger logger = Logger.getLogger(PendingDiamondReclaims.class);
    private static final String PENDING = """
            FROM nro_web_diamond_reclaim
            WHERE server_id=? AND player_id=? AND user_id=? AND status='pending'
            """;
    private static volatile DataSource dataSource;

    private record Reclaim(long id, long orderId, long amount) { }

    private PendingDiamondReclaims() { }

    public static void initialize(DataSource source) {
        dataSource = null;
        try (var connection = source.getConnection(); var query = connection.createStatement();
             var tables = query.executeQuery("""
                     SELECT COUNT(*) FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'
                       AND TABLE_NAME IN ('rto_player','rto_order','nro_web_diamond_reclaim','nro_web_coin_exchange')
                     """)) {
            if (!tables.next() || tables.getInt(1) != 4) {
                logger.warn("NRO diamond reclaims unavailable. Import 05-NRO-DIAMOND-RECLAIMS.sql.");
                return;
            }
            dataSource = source;
            logger.info("NRO diamond reclaims ready.");
        } catch (SQLException error) {
            logger.warn("Could not initialize NRO diamond reclaims.", error);
        }
    }

    // The login path holds the session lock after the previous session has saved its balance.
    public static void apply(PlayerData player) throws SQLException {
        DataSource source = dataSource;
        if (source == null) {
            return;
        }
        try (Connection connection = source.getConnection()) {
            try (var query = connection.prepareStatement("SELECT id " + PENDING + " LIMIT 1")) {
                bindPlayer(query, player);
                try (var pending = query.executeQuery()) {
                    if (!pending.next()) {
                        return;
                    }
                }
            }
            connection.setAutoCommit(false);
            try {
                int finalBalance = applyPending(connection, player);
                connection.commit();
                player.diamond = finalBalance;
            } catch (SQLException | RuntimeException error) {
                try {
                    connection.rollback();
                } catch (SQLException rollback) {
                    error.addSuppressed(rollback);
                }
                throw new SQLException("Failed to apply NRO diamond reclaims for character " + player.id, error);
            }
        }
    }

    private static int applyPending(Connection connection, PlayerData player) throws SQLException {
        int start;
        try (var query = connection.prepareStatement("""
                SELECT diamond FROM rto_player WHERE server=? AND id=? AND user_id=? FOR UPDATE
                """)) {
            bindPlayer(query, player);
            try (var row = query.executeQuery()) {
                if (!row.next()) {
                    throw new SQLException("The character no longer matches the reclaim target.");
                }
                start = row.getInt("diamond");
            }
        }

        List<Reclaim> pending = new ArrayList<>();
        try (var query = connection.prepareStatement("SELECT id,order_id,amount " + PENDING + " ORDER BY id FOR UPDATE")) {
            bindPlayer(query, player);
            try (var rows = query.executeQuery()) {
                while (rows.next()) {
                    pending.add(new Reclaim(rows.getLong("id"), rows.getLong("order_id"), rows.getLong("amount")));
                }
            }
        }
        int balance = start;
        try (var order = connection.prepareStatement("""
                SELECT o.diamond-COALESCE((SELECT SUM(r.amount) FROM nro_web_diamond_reclaim r
                    WHERE r.order_id=o.id AND r.status='applied'),0)
                FROM rto_order o
                WHERE o.id=? AND o.server=? AND o.user_id=? AND o.status=1 AND o.diamond>0
                    AND o.type IN (0,1,2,5)
                    AND (o.type<>5 OR EXISTS (SELECT 1 FROM nro_web_coin_exchange x
                        WHERE x.id=o.order_id AND x.player_id=? AND x.rto_user_id=o.user_id
                            AND x.server_id=o.server AND x.diamonds=o.diamond AND x.delivered_at IS NOT NULL))
                """);
             var save = connection.prepareStatement("""
                UPDATE nro_web_diamond_reclaim
                SET status=?,balance_before=?,balance_after=?,processed_at=CURRENT_TIMESTAMP
                WHERE id=? AND status='pending'
                """)) {
            order.setInt(2, player.server);
            order.setInt(3, player.userId);
            order.setInt(4, player.id);
            for (Reclaim reclaim : pending) {
                order.setLong(1, reclaim.orderId());
                long remaining;
                try (var result = order.executeQuery()) {
                    remaining = result.next() ? result.getLong(1) : 0;
                }
                int before = balance;
                String status;
                if (reclaim.amount() < 1 || reclaim.amount() > remaining) {
                    status = "invalid_order";
                } else if (reclaim.amount() > balance) {
                    status = "insufficient";
                } else {
                    status = "applied";
                    balance -= (int) reclaim.amount();
                }
                save.setString(1, status);
                save.setInt(2, before);
                save.setInt(3, balance);
                save.setLong(4, reclaim.id());
                if (save.executeUpdate() != 1) {
                    throw new SQLException("The reclaim request changed during settlement.");
                }
            }
        }
        if (balance != start) {
            try (var update = connection.prepareStatement("""
                    UPDATE rto_player SET diamond=? WHERE server=? AND id=? AND user_id=?
                    """)) {
                update.setInt(1, balance);
                update.setInt(2, player.server);
                update.setInt(3, player.id);
                update.setInt(4, player.userId);
                if (update.executeUpdate() != 1) {
                    throw new SQLException("The reclaimed diamond balance was not saved.");
                }
            }
        }
        return balance;
    }

    private static void bindPlayer(PreparedStatement query, PlayerData player) throws SQLException {
        query.setInt(1, player.server);
        query.setInt(2, player.id);
        query.setInt(3, player.userId);
    }
}
