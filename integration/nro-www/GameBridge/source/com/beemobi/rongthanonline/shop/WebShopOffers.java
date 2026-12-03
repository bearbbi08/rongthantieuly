package com.beemobi.rongthanonline.shop;

import com.beemobi.rongthanonline.entity.player.Player;
import com.beemobi.rongthanonline.item.ItemManager;
import com.beemobi.rongthanonline.item.ItemShop;
import org.apache.log4j.Logger;

import javax.sql.DataSource;
import java.sql.SQLException;
import java.util.ArrayList;
import java.util.EnumMap;
import java.util.EnumSet;
import java.util.HashSet;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

public final class WebShopOffers {
    private static final Logger logger = Logger.getLogger(WebShopOffers.class);
    private static final EnumSet<ShopType> SHOP_TYPES = EnumSet.of(ShopType.SHOP_BUNMA_OTHER,
            ShopType.SHOP_BUNMA_EQUIP, ShopType.SHOP_AMULET_OTHER, ShopType.SHOP_CLAN);
    private static final EnumSet<TypePrice> CURRENCIES = EnumSet.of(TypePrice.COIN, TypePrice.COIN_LOCK,
            TypePrice.DIAMOND, TypePrice.RUBY);
    private static volatile Map<ShopType, Map<ItemKey, Offer>> shopOffers = Map.of();

    private record ItemKey(int id, TypePrice currency) { }
    private record Offer(int price, boolean enabled) { }

    private WebShopOffers() { }

    public static void initialize(DataSource source, int serverId) {
        var available = new EnumMap<ShopType, Map<ItemKey, Offer>>(ShopType.class);
        try (var conn = source.getConnection(); var query = conn.prepareStatement("""
                SELECT shop,item_id,currency,price,enabled FROM nro_web_shop_offer WHERE server_id=? ORDER BY id
                """)) {
            query.setInt(1, serverId);
            try (var result = query.executeQuery()) {
                while (result.next()) {
                    try {
                        ShopType shop = ShopType.valueOf(result.getString("shop"));
                        TypePrice currency = TypePrice.valueOf(result.getString("currency"));
                        int price = result.getInt("price");
                        if (SHOP_TYPES.contains(shop) && CURRENCIES.contains(currency) && price > 0) {
                            available.computeIfAbsent(shop, ignored -> new LinkedHashMap<>())
                                    .put(new ItemKey(result.getInt("item_id"), currency), new Offer(price, result.getBoolean("enabled")));
                        }
                    } catch (IllegalArgumentException invalid) {
                        logger.warn("Skipped an unknown NRO shop or currency.");
                    }
                }
            }
            shopOffers = Map.copyOf(available);
            logger.info("NRO web shop offers ready.");
        } catch (SQLException error) {
            shopOffers = Map.of();
            logger.warn("NRO web shop offers unavailable. Check 06-NRO-NEW-WEBSITE.sql and Java SQL privileges.");
        }
    }

    public static LinkedHashMap<String, List<ItemShop>> apply(ShopType shop, Player player,
            LinkedHashMap<String, List<ItemShop>> inventory) {
        var overrides = shopOffers.get(shop);
        if (overrides == null || overrides.isEmpty() || inventory == null) {
            return inventory;
        }

        var matched = new HashSet<ItemKey>();
        var updated = new LinkedHashMap<String, List<ItemShop>>();
        inventory.forEach((tab, items) -> {
            var visible = new ArrayList<ItemShop>(items.size());
            for (ItemShop item : items) {
                if (item == null || item.template == null) {
                    continue;
                }
                var key = new ItemKey(item.template.id, item.typePrice);
                var offer = overrides.get(key);
                if (offer != null) {
                    matched.add(key);
                    if (!offer.enabled()) {
                        continue;
                    }
                    if (!item.isRepurchase && !item.isSaleCard) {
                        item.price = offer.price();
                    }
                }
                visible.add(item);
            }
            updated.put(tab, visible);
        });

        var extras = new ArrayList<ItemShop>();
        overrides.forEach((key, offer) -> {
            if (!offer.enabled() || matched.contains(key) || extras.size() >= Short.MAX_VALUE) {
                return;
            }
            var template = ItemManager.getInstance().itemTemplates.get(key.id());
            if (template != null && (template.gender == -1 || template.gender == player.gender)
                    && template.type != 15 && template.type != 16 && template.type != 22 && template.type != 668
                    && key.id() != 660 && key.id() != 661 && key.id() != 668) {
                var item = new ItemShop(template, 1, key.currency(), offer.price());
                item.isLock = true;
                extras.add(item);
            }
        });
        if (!extras.isEmpty()) {
            updated.put("SPARKS", extras);
        }
        return updated;
    }
}
