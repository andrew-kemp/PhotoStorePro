# Photography Theme with Azure Integration

This WordPress theme now includes full integration between the portfolio and store, plus Azure Blob Storage for efficient image management.

## Features

### Portfolio & Store Integration
- All photos are managed through the **Store Admin** interface
- Portfolio automatically displays photos marked as "portfolio-ready"
- Photos in portfolio link back to the store for purchasing
- Unified photo management system

### Azure Blob Storage Integration
- Original high-resolution photos are automatically uploaded to Azure Blob Storage
- Thumbnails and watermarked images remain local for fast loading
- Saves hosting space and bandwidth
- Secure downloads with SAS tokens

### Photo Management
- Upload photos through WordPress admin
- Automatic thumbnail generation
- Watermark application for display versions
- Portfolio metadata management (captions, tags, orientation)
- Panoramic photo detection

## Setup Instructions

### 1. Configure Azure Storage (Optional but Recommended)

1. Create an Azure Storage Account
2. Create a container named "photos" (or your preferred name)
3. Get your storage account name and access key from Azure Portal
4. In WordPress admin, go to **Store Admin > Store Settings**
5. Configure Azure Storage settings:
   - **Storage Account Name**: Your Azure storage account name
   - **Storage Account Key**: Primary or secondary access key from Azure
   - **Container Name**: "photos" (or your container name)
   - **Enable Azure Storage**: Check this box
6. Test the connection using the "Test Azure Storage Connection" button

### 2. Upload Photos

1. Go to **Store Admin > Store Photos** in WordPress admin
2. Upload your high-resolution photos
3. Photos will automatically:
   - Be uploaded to Azure (if enabled)
   - Have thumbnails created locally
   - Have watermarked display versions created
   - Be available in the store

### 3. Portfolio Management

For each photo in the Store Photos admin:

1. **Add to Portfolio**: Toggle to show/hide in portfolio
2. **Caption**: Add descriptive text for portfolio display
3. **Tags**: Add comma-separated tags (landscape, portrait, nature, etc.)
4. **Orientation**: Mark as normal or panoramic

### 4. How It Works

#### File Storage Strategy
- **Original files**: Stored in Azure Blob Storage (if enabled) or locally
- **Thumbnails**: Always stored locally at `/wp-content/uploads/store-photos/thumbs/`
- **Watermarked display**: Always stored locally at `/wp-content/uploads/store-photos/display/`

#### Portfolio Display
- Shows photos marked as "portfolio-ready" (default: all photos)
- Filtered by tags using the portfolio filter buttons
- Click "View in Store" to see pricing and purchase options

#### Store Display
- Shows all photos in the store
- Uses watermarked versions for viewing
- Provides secure download links for purchased photos
- Purchase system connects to your existing store functionality

## File Structure

```
/wp-content/uploads/store-photos/
├── original-photo.jpg          # Original files (local backup)
├── thumbs/
│   └── original-photo-thumb.jpg   # Thumbnail versions
└── display/
    └── original-photo_display.jpg # Watermarked display versions
```

## Azure Benefits

When Azure Storage is enabled:

1. **Space Savings**: Original high-res files don't consume local hosting space
2. **Performance**: Faster local site since only thumbnails/watermarks are served locally
3. **Scalability**: Azure handles large file storage and global distribution
4. **Security**: SAS tokens provide secure, time-limited access to original files
5. **Backup**: Automatic cloud backup of your original photos

## Troubleshooting

### Azure Connection Issues
1. Verify storage account name and key are correct
2. Ensure the container exists and has blob access
3. Check the test connection in Store Settings
4. Review error logs in WordPress admin

### Photo Upload Issues
1. Check file size limits (WordPress and server)
2. Verify file permissions on `/wp-content/uploads/`
3. Ensure GD library is available for image processing
4. Check watermark configuration in Store Settings

### Portfolio Not Displaying
1. Ensure photos are marked "Add to Portfolio"
2. Check that photos exist and are accessible
3. Verify portfolio page template is correct
4. Clear any caching plugins

## Support

For technical issues, check:
1. WordPress error logs
2. Server error logs
3. Azure Storage logs (if using Azure)
4. Store Settings debug options

## Workflow Summary

1. **Upload**: Photos go to Azure + local processing
2. **Display**: Portfolio shows watermarked versions
3. **Store**: Customers see watermarked previews
4. **Purchase**: Secure Azure download links for originals
5. **Manage**: Single admin interface for everything

This integration provides a professional photography workflow with cloud storage benefits!