# Digital Product Passport Platform — REST API Reference

Base URL: `/api`  
Content-Type: `application/json`  
Authentication: Active PHP session cookie **or** `Authorization: Bearer <api_token>` / `X-API-Key: <api_token>`.

## Endpoints

### 1. Register Product
- **Method & Path:** `POST /api/products`
- **Authorized Roles:** `MANUFACTURER`, `ADMIN`
- **Request Body:**
```json
{
  "name": "EcoVolt Modular Laptop",
  "category": "Electronics",
  "brand": "EcoTech",
  "manufacture_date": "2026-10-01",
  "origin": "Bengaluru, India",
  "batch_code": "BATCH-2026-10A",
  "sustainability_notes": "Modular replaceable battery",
  "materials": [
    { "material_type": "Recycled Aluminum", "percentage": 60, "source": "Hindalco", "is_recycled": true }
  ]
}
```
- **Responses:** `201 Created`, `401 Unauthorized`, `403 Forbidden`, `409 Conflict`, `422 Unprocessable Entity`

### 2. Retrieve Product Record
- **Method & Path:** `GET /api/products/{productId}`
- **Authorized Roles:** Any authenticated user (owner identity and internal manufacturer notes are filtered by RBAC)
- **Responses:** `200 OK`, `401 Unauthorized`, `404 Not Found`

### 3. Retrieve Digital Product Passport
- **Method & Path:** `GET /api/passports/{productId}`
- **Access:** Public or authenticated (applies RBAC visibility rules and logs QR/API passport inspection)
- **Responses:** `200 OK`, `404 Not Found`

### 4. Add Lifecycle Event
- **Method & Path:** `POST /api/products/{productId}/events`
- **Authorized Roles:** Enforced per `event_type` (`MANUFACTURED`, `SOLD`, `REPAIRED`, `RESOLD`, `RECYCLED`)
- **Request Body:**
```json
{
  "event_type": "REPAIRED",
  "event_data": { "notes": "Battery replaced" }
}
```
- **Responses:** `201 Created`, `401 Unauthorized`, `403 Forbidden`, `404 Not Found`, `422 Unprocessable Entity`

### 5. Record Ownership Transfer
- **Method & Path:** `POST /api/products/{productId}/ownership-transfers`
- **Authorized Roles:** Current product owner, `RESELLER`, or `ADMIN`
- **Request Body:**
```json
{
  "to_owner": "consumer",
  "notes": "Retail purchase"
}
```
- **Responses:** `201 Created`, `401 Unauthorized`, `403 Forbidden`, `404 Not Found`, `422 Unprocessable Entity`

### 6. Record Repair / Service Event
- **Method & Path:** `POST /api/products/{productId}/repairs`
- **Authorized Roles:** `REPAIRER`, `ADMIN`
- **Request Body:**
```json
{
  "repair_date": "2026-11-10",
  "description": "Replaced cooling fan",
  "parts_replaced": "OEM Fan EC-14",
  "condition_after": "GOOD"
}
```
- **Responses:** `201 Created`, `401 Unauthorized`, `403 Forbidden`, `404 Not Found`, `422 Unprocessable Entity`

### 7. Record Resale Event
- **Method & Path:** `POST /api/products/{productId}/resale`
- **Authorized Roles:** `RESELLER`, `ADMIN`
- **Request Body:**
```json
{
  "condition_grade": "REFURBISHED_GRADE_A",
  "to_owner": "consumer2",
  "notes": "Passed 24-point circular inspection"
}
```
- **Responses:** `201 Created`, `401 Unauthorized`, `403 Forbidden`, `404 Not Found`, `422 Unprocessable Entity`

### 8. Record Recycling / End-of-Life Event
- **Method & Path:** `POST /api/products/{productId}/recycling`
- **Authorized Roles:** `RECYCLER`, `ADMIN`
- **Request Body:**
```json
{
  "recycling_date": "2026-11-20",
  "method": "Hydrometallurgical recovery",
  "recovery_percentage": 94.5,
  "notes": "Closed-loop cell recovery"
}
```
- **Responses:** `201 Created`, `401 Unauthorized`, `403 Forbidden`, `404 Not Found`, `422 Unprocessable Entity`

### 9. Verify Product Authenticity & Provenance Chain
- **Method & Path:** `GET /api/products/{productId}/verify`
- **Access:** Public or authenticated
- **Responses:** `200 OK` (registered), `404 Not Found` (unregistered), `400 Bad Request` (invalid ID format)
