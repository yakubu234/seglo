-- Movement types are consumed by the stock repository: 1 = in, 2 = out.
CREATE VIEW view_stock_detail AS
    SELECT item_id, outlet_id, company_id, item_type,
           item_description AS expiry_imei_serial, stock_quantity, 1 AS type
    FROM set_opening_stocks WHERE del_status = 'Live'
    UNION ALL
    SELECT item_id, outlet_id, company_id, item_type, expiry_imei_serial, quantity_amount, 1
    FROM purchase_details WHERE del_status = 'Live'
    UNION ALL
    SELECT item_id, outlet_id, company_id, item_type, expiry_imei_serial, qty, 2
    FROM sale_details WHERE del_status = 'Live' AND COALESCE(item_type, '') <> 'Service_Product'
    UNION ALL
    SELECT item_id, outlet_id, company_id, item_type, expiry_imei_serial, return_quantity_amount, 1
    FROM sale_return_details WHERE del_status = 'Live'
    UNION ALL
    SELECT item_id, outlet_id, company_id, item_type, expiry_imei_serial, return_quantity_amount, 2
    FROM purchase_return_details
    WHERE del_status = 'Live' AND return_status <> 'draft'
    UNION ALL
    SELECT item_id, outlet_id, company_id, item_type, expiry_imei_serial_in, return_quantity_amount, 1
    FROM purchase_return_details
    WHERE del_status = 'Live' AND return_status = 'taken_by_sup_pro_returned'
    UNION ALL
    SELECT item_id, outlet_id, company_id, item_type, expiry_imei_serial, damage_quantity, 2
    FROM damage_details WHERE del_status = 'Live'
    UNION ALL
    SELECT item_id, from_outlet_id, company_id, item_type, expiry_imei_serial, quantity_amount, 2
    FROM transfer_details WHERE del_status = 'Live' AND status IN (2, 3)
    UNION ALL
    SELECT item_id, to_outlet_id, company_id, item_type, expiry_imei_serial, quantity_amount, 1
    FROM transfer_details WHERE del_status = 'Live' AND status = 3;

CREATE VIEW view_stock_detail2 AS
    SELECT item_id, outlet_id, company_id, item_type, expiry_imei_serial,
           CASE WHEN type = 1 THEN stock_quantity ELSE -stock_quantity END AS stock_quantity
    FROM view_stock_detail;
