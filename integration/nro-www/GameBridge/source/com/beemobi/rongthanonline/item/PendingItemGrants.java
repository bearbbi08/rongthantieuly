package com.beemobi.rongthanonline.item;

import com.beemobi.rongthanonline.data.PlayerData;
import com.beemobi.rongthanonline.entity.player.Player;
import com.beemobi.rongthanonline.entity.player.json.ItemGiftInfo;
import com.beemobi.rongthanonline.entity.player.json.ItemInfo;
import com.beemobi.rongthanonline.util.Utils;
import com.google.gson.JsonArray;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;
import com.google.gson.JsonParser;
import org.apache.log4j.Logger;

import javax.sql.DataSource;
import java.sql.Connection;
import java.sql.SQLException;
import java.util.ArrayList;
import java.util.List;

public final class PendingItemGrants {
    private record Grant(long id, int itemId, int quantity, int expiry, boolean locked, boolean maxStats) { }

    private static final Logger logger = Logger.getLogger(PendingItemGrants.class);
    private static volatile DataSource dataSource;

    private PendingItemGrants() { }

    public static void initialize(DataSource source) {
        try (var connection = source.getConnection(); var query = connection.createStatement();
             var result = query.executeQuery("SELECT id FROM nro_web_item_grant WHERE 1 = 0")) {
            dataSource = source;
            logger.info("Web item grants ready.");
        } catch (SQLException exception) {
            logger.warn("Item grants unavailable. Import 01-NRO-WWW.sql and check the Java database account.");
        }
    }

    // Called under the session login lock before the character enters the game.
    public static void deliver(PlayerData player) throws SQLException {
        DataSource source = dataSource;
        if (source == null) {
            return;
        }
        try (Connection connection = source.getConnection()) {
            connection.setAutoCommit(false);
            try {
                List<Grant> grants = waiting(connection, player);
                String inventory = grants.isEmpty() ? null : deliver(connection, player, grants);
                connection.commit();
                if (inventory != null) {
                    player.itemsBag = inventory;
                }
            } catch (SQLException | RuntimeException failure) {
                try {
                    connection.rollback();
                } catch (SQLException rollbackError) {
                    failure.addSuppressed(rollbackError);
                }
                throw new SQLException("Item grant transaction failed for character " + player.id, failure);
            }
        }
    }

    private static List<Grant> waiting(Connection connection, PlayerData player) throws SQLException {
        List<Grant> grants = new ArrayList<>();
        try (var query = connection.prepareStatement("""
                SELECT id, item_id, quantity, expiry_days, item_locked, max_stats
                FROM nro_web_item_grant
                WHERE server_id = ? AND player_id = ? AND status IN ('pending', 'bag_full')
                ORDER BY status, id LIMIT 32 FOR UPDATE
                """)) {
            query.setInt(1, player.server);
            query.setInt(2, player.id);
            try (var rows = query.executeQuery()) {
                while (rows.next()) {
                    grants.add(new Grant(rows.getLong(1), rows.getInt(2), rows.getInt(3), rows.getInt(4),
                            rows.getBoolean(5), rows.getBoolean(6)));
                }
            }
        }
        return grants;
    }

    private static String deliver(Connection connection, PlayerData player, List<Grant> grants) throws SQLException {
        String inventory;
        try (var query = connection.prepareStatement(
                "SELECT item_bag FROM rto_player WHERE id = ? AND server = ? FOR UPDATE")) {
            query.setInt(1, player.id);
            query.setInt(2, player.server);
            try (var rows = query.executeQuery()) {
                if (!rows.next()) {
                    throw new SQLException("Character disappeared before item delivery.");
                }
                inventory = rows.getString(1);
            }
        }

        JsonObject bag = readBag(inventory);
        JsonArray items = bag == null ? null : bag.getAsJsonArray("items");
        int originalCount = items == null ? 0 : items.size();
        int size = bag == null ? 0 : Math.max(Player.DEFAULT_BAG, bag.get("size").getAsInt());
        int offlineDays = player.resetTime == null ? 0 : Math.max(0, Utils.getCountDay(player.resetTime));
        try (var update = connection.prepareStatement("""
                UPDATE nro_web_item_grant SET status = ?, delivered_at = IF(? = 'delivered', CURRENT_TIMESTAMP, NULL)
                WHERE id = ?
                """)) {
            for (Grant grant : grants) {
                String status = items == null ? "invalid" : addToBag(items, size, offlineDays, grant);
                update.setString(1, status);
                update.setString(2, status);
                update.setLong(3, grant.id());
                update.addBatch();
            }
            update.executeBatch();
        }
        if (items == null || items.size() == originalCount) {
            return inventory;
        }
        String updated = bag.toString();
        try (var update = connection.prepareStatement(
                "UPDATE rto_player SET item_bag = ? WHERE id = ? AND server = ?")) {
            update.setString(1, updated);
            update.setInt(2, player.id);
            update.setInt(3, player.server);
            if (update.executeUpdate() != 1) {
                throw new SQLException("Character inventory was not saved.");
            }
        }
        return updated;
    }

    private static JsonObject readBag(String inventory) {
        try {
            JsonObject bag = JsonParser.parseString(inventory).getAsJsonObject();
            JsonArray items = bag.getAsJsonArray("items");
            if (items.size() > Math.max(Player.DEFAULT_BAG, bag.get("size").getAsInt())) {
                return null;
            }
            for (JsonElement saved : items) {
                // Match the same deserialization the game uses on login.
                new Item(Utils.gson.fromJson(saved, ItemInfo.class));
            }
            return bag;
        } catch (RuntimeException invalid) {
            return null;
        }
    }

    private static String addToBag(JsonArray items, int size, int offlineDays, Grant grant) {
        ItemTemplate template = ItemManager.getInstance().itemTemplates.get(grant.itemId());
        if (template == null || template.type == ItemType.TYPE_XU || template.type == ItemType.TYPE_DIAMOND
                || template.type == ItemType.TYPE_AMULET || template.type == ItemName.EXP
                || template.id == ItemName.XU_KHOA || template.id == ItemName.RUBY || template.id == ItemName.EXP
                || grant.quantity() < 1 || grant.quantity() > 30000 || grant.expiry() < 0 || grant.expiry() > 365) {
            return "invalid";
        }
        int stack = template.isUpToUp ? Math.max(1, template.maxQuantity) : 1;
        int needed = (grant.quantity() - 1) / stack + 1;
        if (needed > size) {
            return "invalid";
        }
        if (needed > size - items.size()) {
            return "bag_full";
        }

        ItemGiftInfo info = new ItemGiftInfo();
        info.id = template.id;
        info.quantity = Math.min(grant.quantity(), stack);
        info.expiry = grant.expiry();
        info.isLock = grant.locked() || template.isLock;
        info.isDefault = true;
        info.isMax = grant.maxStats();
        Item item = new Item(info);
        if (item.getExpiry() > 0 && offlineDays > 0) {
            // The game's first daily reset subtracts time elapsed before this login.
            item.setExpiry(Math.addExact(item.getExpiry(), offlineDays));
        }
        for (int remaining = grant.quantity(); remaining > 0; remaining -= item.quantity) {
            item.quantity = Math.min(remaining, stack);
            items.add(JsonParser.parseString(item.toJsonObject().toString()));
        }
        return "delivered";
    }
}
