# Workspace guide

Food Relay tracks one product and one unit per donation. A donation closes when all collected units have an outcome and every assigned delivery has a receipt.

The coordinator overview is a street with four stops: the donor's stall, the sorting room, the van and the kitchen. Each sign counts what waits at that stop and opens its queue. The crates in front of it are donations: select one to open its record. A red mark means that it is late. **Needs attention** highlights overdue work and discrepancies. **Today’s pickups** links directly to each donation and the filtered pickup planner.

| Role | What members can do |
| --- | --- |
| Coordinator | Manage partners and members, plan pickups, allocate and dispatch deliveries, correct quantities, resolve discrepancies and review reports. |
| Donor | Announce their organization's donations and follow the pickup and delivery progress. |
| Receiving site | View their assigned deliveries and record what arrived. |

## Pick up donations

Open **Pickups** to review today's, upcoming and overdue collections. Open a record to confirm its requested date or set a new date and time window. The donor sees the confirmed schedule. Pickup cards show the donation address and the donor's operational contact.

A donor or coordinator can cancel a donation before collection and record a reason. The canceled record remains in the donation history and CSV.

Before collection, use **Edit donation details** to update the product, unit, offered quantity or pickup information. Changing a confirmed pickup’s date or address requires the coordinator to confirm the schedule again. Coordinators can see the edited fields in the activity history.

When announcing or editing a donation, donors can record the best-before date printed on the product packaging. Coordinators and receiving sites can view it on the donation record. This date is optional and does not replace checking the product label.

## Dispatch and confirm receipt

Split a collection among the receiving sites and open **Dispatch** to confirm each departure. Dispatch cards include the site's address, contact and handoff instructions. Site members can see those details on their own deliveries. A coordinator can cancel a delivery before departure and make its quantity available again.

At dispatch, set how many hours the site has to confirm receipt. The default is 24 hours. **Overdue receipts** lists missed deadlines in order and includes the site contact and a receipt form. **Refresh queue** rechecks outstanding receipts. Receiving site members also see the deadline on their own deliveries.

Use **Log receipt follow-up** to save what happened when you contacted the receiving site. Enter a number of hours to schedule the next check. **Follow-ups due** lists scheduled checks that have reached their time. Each new note replaces the previous check, and a note with an empty delay clears it. Coordinators can review earlier notes in the donation history. These notes and checks are internal to coordination. The original receipt deadline still applies.

The workspace uses `Africa/Casablanca` for pickup scheduling by default. Set `FOOD_RELAY_PICKUP_TIMEZONE` to change it. Set `FOOD_RELAY_RECEIPT_WINDOW_HOURS` to a whole number from 1 to 720 to change the default receipt window. Earlier deliveries with a departure timestamp use the configured default.

## Account for shortages and remaining food

Open **Discrepancies** to find incomplete deliveries, oldest receipt first. Record all or part of a shortage as returned, damaged or other, with a note for each entry. The delivery leaves the queue once the shortage is fully accounted for.

A coordinator can correct the collected quantity or a receipt with a reason. The history records both quantities. Receipt corrections are available until the first discrepancy resolution. If food cannot be sent to a site, use **Account for unallocated food** to record its outcome and remove it from the available balance.

## Manage people and review activity

In **Team**, coordinators can create partner organizations, save addresses and operational contacts, and generate invitation links. Links expire after 48 hours and are used once. Suspending a member invalidates their sessions. Signed-in members can change their password in **Account**, which signs out their other sessions.

Open **Reports** to review an inclusive pickup date range. Reports use the confirmed date when available. Quantities stay separate by unit and are grouped by receiving site and by week or month. Receipt totals distinguish open overdue deliveries from receipts recorded after their deadlines. Canceled donations are counted separately. The export uses the same date range.

**Notifications** shows updates relevant to the signed-in role. Opening a notification marks it as read and opens its donation. **Mark all as read** covers the updates fetched in that inbox. The unread badge refreshes while the page is visible.

Choose English or French on the sign-in page or in the workspace. Search by product, donor or reference such as `FR-0004`. Workspace sections and donation filters can be bookmarked. **Copy donation link** shares the record with a teammate who has access.

## Try the sample records

All demo records are fictional. Use the password set in [the demo setup](../README.md#run-the-demo).

| Record | Exercise |
| --- | --- |
| **Seasonal vegetables** | Sign in as `coordinator@example.test`. In **Discrepancies**, record one crate as **Returned** and the other as **Damaged**. The history shows 38 crates received and two crates accounted for. |
| **Apples** | Schedule a date and time window from **Pickups** as the coordinator. Sign in as `donor@example.test` to view the schedule. |
| **Baguettes** | Open **Follow-ups due** on the overview. Read the last note and schedule a new check. Sign in as `receiver@example.test` to record receipt. |
| **Carrots** | As the coordinator, allocate 10 kg to Centre Al Amal if no delivery exists, then confirm departure in **Dispatch**. Sign in as `receiver-two@example.test` to record receipt. |

The demo also holds four weeks of finished deliveries for **Reports**. `receiver@example.test` belongs to Maison Solidaire, `receiver-two@example.test` to Centre Al Amal and `receiver-three@example.test` to Cantine des Écoles.
