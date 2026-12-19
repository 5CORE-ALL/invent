                    <div class="modal fade" id="listingPublishModal" tabindex="-1" aria-labelledby="listingPublishModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="listingPublishModalLabel">Publish listings</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <p class="listing-publish-modal-note" id="listing-publish-modal-note">
                                        Only SKUs you check are published. Nothing else is added automatically.
                                    </p>
                                    <div id="listing-publish-mode-box" class="listing-publish-mode" role="radiogroup" aria-label="How do you want to list?">
                                        <label class="listing-publish-mode-card">
                                            <input type="radio" name="listing-publish-mode" value="single" checked>
                                            <span>
                                                <strong>Single listing</strong>
                                                <em>Each checked SKU becomes its own listing. Use this when sizes/colors should not be grouped.</em>
                                            </span>
                                        </label>
                                        <label class="listing-publish-mode-card">
                                            <input type="radio" name="listing-publish-mode" value="variation">
                                            <span>
                                                <strong>Variation listing</strong>
                                                <em>One listing with the SKUs you check. Suggested siblings start unchecked — you pick the group.</em>
                                            </span>
                                        </label>
                                    </div>
                                    <div id="listing-publish-wayfair-category" class="listing-publish-category lp-shared-cat" @if(($publishChannel ?? '') !== 'wayfair') hidden @endif>
                                        <label>Suggested Wayfair class</label>
                                        <div id="listing-publish-wayfair-category-path" class="listing-publish-category-path">Matching from a listed sibling or title…</div>
                                        <input type="hidden" id="listing-publish-wayfair-class-id" value="">
                                        <label for="listing-publish-wayfair-class-name">Class</label>
                                        <div class="listing-publish-cat-wrap">
                                            <input type="text" id="listing-publish-wayfair-class-name" class="form-control form-control-sm" placeholder="e.g. Guitar Stands" autocomplete="off">
                                            <div id="listing-publish-wayfair-class-results" class="listing-publish-cat-results"></div>
                                        </div>
                                        <small>Type to search Wayfair classes. Click one from the list. If you leave this blank, we copy the class from a listed sibling or match the title.</small>
                                    </div>
                                    <div id="listing-publish-aliexpress-category" class="listing-publish-category" hidden>
                                        <div class="lp-shared-cat">
                                        <label>Suggested AliExpress category</label>
                                        <div id="listing-publish-aliexpress-category-path" class="listing-publish-category-path">Matching from the product type…</div>
                                        <input type="hidden" id="listing-publish-category-id" value="">
                                        <label for="listing-publish-category-name">Or type a category name</label>
                                        <input type="text" id="listing-publish-category-name" class="form-control form-control-sm" placeholder="e.g. Guitar Capos" autocomplete="off">
                                        <small>Use the category name, like other marketplaces. You do not need a category ID.</small>
                                        </div>
                                        <div id="listing-publish-aliexpress-weight" class="listing-publish-weight-row">
                                            <label for="listing-publish-weight-lb">Package weight (lb)</label>
                                            <input type="number" id="listing-publish-weight-lb" class="form-control form-control-sm" placeholder="e.g. 3.35" min="0.01" step="0.01">
                                            <small id="listing-publish-weight-note">Looking up Dim/Wt Master (lb). We convert this for AliExpress.</small>
                                        </div>
                                    </div>
                                    <div id="listing-publish-ebay-category" class="listing-publish-category lp-shared-cat" @if(!in_array($publishChannel ?? '', ['ebay', 'ebay1', 'ebayone', 'ebay2', 'ebaytwo', 'ebay3', 'ebaythree'], true)) hidden @endif>
                                        <label>Suggested eBay category</label>
                                        <div id="listing-publish-ebay-category-path" class="listing-publish-category-path">Matching from a listed sibling or title…</div>
                                        <input type="hidden" id="listing-publish-ebay-category-id" value="">
                                        <label for="listing-publish-ebay-category-name">Category</label>
                                        <div class="listing-publish-cat-wrap">
                                            <input type="text" id="listing-publish-ebay-category-name" class="form-control form-control-sm" placeholder="e.g. Guitar Speakers" autocomplete="off">
                                            <div id="listing-publish-ebay-category-results" class="listing-publish-cat-results"></div>
                                        </div>
                                        <small>Type to search eBay categories. If you leave this blank, we copy the category from a listed sibling or match the title.</small>
                                    </div>
                                    <div id="listing-publish-tiktok-category" class="listing-publish-category" @if(!in_array($publishChannel ?? '', ['tiktok', 'tiktokshop', 'tiktok1', 'tiktok2', 'tiktokshop2', 'tiktoktwo'], true)) hidden @endif>
                                        <div class="lp-shared-cat">
                                        <label>Suggested TikTok category</label>
                                        <div id="listing-publish-tiktok-category-path" class="listing-publish-category-path">Matching from a listed sibling or title…</div>
                                        <input type="hidden" id="listing-publish-tiktok-category-id" value="">
                                        <label for="listing-publish-tiktok-category-name">Category</label>
                                        <div class="listing-publish-cat-wrap">
                                            <input type="text" id="listing-publish-tiktok-category-name" class="form-control form-control-sm" placeholder="e.g. Guitar Speakers" autocomplete="off">
                                            <div id="listing-publish-tiktok-category-results" class="listing-publish-cat-results"></div>
                                        </div>
                                        </div>
                                        <label for="listing-publish-tiktok-weight-lb">Package weight (lb)</label>
                                        <input type="number" id="listing-publish-tiktok-weight-lb" class="form-control form-control-sm" placeholder="e.g. 3.35" min="0.01" step="0.01">
                                        <small>Type to search TikTok categories. Weight comes from Dim/Wt Master when present; otherwise type it.</small>
                                    </div>
                                    <div id="listing-publish-shein-category" class="listing-publish-category" @if(($publishChannel ?? '') !== 'shein') hidden @endif>
                                        <div class="lp-shared-cat">
                                        <label>Suggested Shein category</label>
                                        <div id="listing-publish-shein-category-path" class="listing-publish-category-path">Matching from a listed sibling or title…</div>
                                        <input type="hidden" id="listing-publish-shein-category-id" value="">
                                        <label for="listing-publish-shein-category-name">Category</label>
                                        <div class="listing-publish-cat-wrap">
                                            <input type="text" id="listing-publish-shein-category-name" class="form-control form-control-sm" placeholder="e.g. Guitar Speakers" autocomplete="off">
                                            <div id="listing-publish-shein-category-results" class="listing-publish-cat-results"></div>
                                        </div>
                                        </div>
                                        <label for="listing-publish-shein-weight-lb">Package weight (lb)</label>
                                        <input type="number" id="listing-publish-shein-weight-lb" class="form-control form-control-sm" placeholder="e.g. 3.35" min="0.01" step="0.01">
                                        <small>Type to search Shein leaf categories. Weight comes from Dim/Wt Master when present; otherwise type it.</small>
                                    </div>
                                    <div id="listing-publish-reverb-category" class="listing-publish-category lp-shared-cat" hidden>
                                        <label>Suggested Reverb category</label>
                                        <div id="listing-publish-reverb-category-path" class="listing-publish-category-path">Matching from the product type…</div>
                                        <input type="hidden" id="listing-publish-category-uuid" value="">
                                        <label for="listing-publish-reverb-category-name">Category</label>
                                        <div class="listing-publish-cat-wrap">
                                            <input type="text" id="listing-publish-reverb-category-name" class="form-control form-control-sm" placeholder="e.g. Stands" autocomplete="off">
                                            <div id="listing-publish-reverb-category-results" class="listing-publish-cat-results"></div>
                                        </div>
                                        <small>Type to search Reverb categories. Click one from the list to use it.</small>
                                    </div>
                                    <div id="listing-publish-newegg-category" class="listing-publish-category lp-shared-cat" @if(!in_array($publishChannel ?? '', ['newegg', 'neweggb2c', 'neweggb2b'], true)) hidden @endif>
                                        <label>Newegg subcategory</label>
                                        <div id="listing-publish-newegg-category-path" class="listing-publish-category-path">Loading Newegg subcategories…</div>
                                        <input type="hidden" id="listing-publish-newegg-category-id" value="">
                                        <label for="listing-publish-newegg-category-name">Category</label>
                                        <div class="listing-publish-cat-wrap">
                                            <input type="text" id="listing-publish-newegg-category-name" class="form-control form-control-sm" placeholder="e.g. speaker stand" autocomplete="off">
                                            <div id="listing-publish-newegg-category-results" class="listing-publish-cat-results"></div>
                                        </div>
                                        <small>Every enabled subcategory comes from the Newegg API. Type to narrow the list, then click one.</small>
                                    </div>
                                    <div id="listing-publish-alibaba-category" class="listing-publish-category lp-shared-cat" @if(($publishChannel ?? '') !== 'alibaba') hidden @endif>
                                        <label for="listing-publish-alibaba-category-pick">Alibaba category</label>
                                        <select id="listing-publish-alibaba-category-pick" class="form-select form-select-sm mb-1" onchange="document.getElementById('listing-publish-alibaba-category-id').value = this.value;">
                                            <option value="">Copy from a listed SKU of the same parent (no category needed)</option>
                                            <optgroup label="Speakers, woofers, subwoofers">
                                                <option value="201967801">Speakers, woofers, horns, car audio, drivers (201967801)</option>
                                                <option value="201931302">Aluminum subwoofer speakers 10"/15" (201931302)</option>
                                                <option value="201934101">Aluminum passive subwoofers 10"/15" (201934101)</option>
                                                <option value="201934501">Subwoofer 18" (201934501)</option>
                                                <option value="518">Subwoofer 12" (518)</option>
                                                <option value="100001017">Car subwoofers, dual voice coil (100001017)</option>
                                                <option value="400399">Megaphone / bullhorn (400399)</option>
                                            </optgroup>
                                            <optgroup label="Microphones">
                                                <option value="201967701">Microphones: XLR, dynamic, karaoke, drum, conga (201967701)</option>
                                                <option value="201468401">Condenser / podcast mic bundles (201468401)</option>
                                                <option value="201500509">XLR plugs (201500509)</option>
                                            </optgroup>
                                            <optgroup label="Cables">
                                                <option value="201220807">Ethernet cable Cat6 (201220807)</option>
                                            </optgroup>
                                            <optgroup label="Stands and seating">
                                                <option value="100005802">Drum thrones and piano benches (100005802)</option>
                                                <option value="127734119">Drum throne, white (127734119)</option>
                                                <option value="202239828">DJ light stands (202239828)</option>
                                                <option value="525">Keyboard stand / piano bench combo (525)</option>
                                                <option value="202220427">Music stand, foldable (202220427)</option>
                                                <option value="4201">Projector mount stands (4201)</option>
                                                <option value="201960404">Speaker stands / mixed (201960404)</option>
                                            </optgroup>
                                            <optgroup label="Guitar accessories and tape">
                                                <option value="100005513">Capos, plastic (100005513)</option>
                                                <option value="4202">Capo (4202)</option>
                                                <option value="4203">Guitar wall hangers (4203)</option>
                                                <option value="800508">Music sheet clips (800508)</option>
                                                <option value="202056209">Gaffers tape (202056209)</option>
                                            </optgroup>
                                        </select>
                                        <label for="listing-publish-alibaba-category-id" class="small text-muted">Category id (filled by the list above, or type an id)</label>                                        <input type="text" id="listing-publish-alibaba-category-id" class="form-control form-control-sm" placeholder="Only if this parent has no listed Alibaba SKU" inputmode="numeric" autocomplete="off">
                                        <small>Leave this blank when another SKU in the same parent is already on Alibaba. We copy that product’s category. Std Prc from LMP Overall is the price.</small>
                                    </div>
                                    <div id="listing-publish-groups"></div>
                                    <div id="listing-publish-progress"></div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="button" class="btn btn-primary" id="listing-publish-confirm">
                                        <i class="fas fa-cloud-upload-alt"></i> Publish listing(s)
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div id="listing-publish-status" class="listing-publish-status-overlay" hidden>
                        <div class="listing-publish-status-card" role="alertdialog" aria-modal="true" aria-labelledby="listing-publish-status-title">
                            <div id="listing-publish-status-icon" class="listing-publish-status-icon"></div>
                            <h3 id="listing-publish-status-title">Publishing…</h3>
                            <p id="listing-publish-status-message" class="listing-publish-status-message"></p>
                            <button type="button" class="btn btn-primary" id="listing-publish-status-close" hidden>Close</button>
                        </div>
                    </div>

{{-- Asks for fields a marketplace says are missing, then publishes again (any channel that answers with missing_attributes). --}}
@include('partials.temu-missing-attributes')
